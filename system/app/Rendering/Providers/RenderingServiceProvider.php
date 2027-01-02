<?php

declare(strict_types=1);

namespace App\Rendering\Providers;

use App\Api\Http\RequireApiKey;
use App\Builder\Models\StyleClass;
use App\Content\Conditions\Visitor;
use App\Content\Embeds\Embeds;
use App\Content\Entries\CollectionRules;
use App\Content\Entries\EntryExtensions;
use App\Content\Events\EntryExpired;
use App\Content\Events\ListPrefixChanged;
use App\Content\Events\PublicContentChanged;
use App\Content\Menus\Menu;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Core\Access\CapabilityRegistry;
use App\Core\Backup\Restored;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Leads\LeadSources;
use App\Core\Models\User;
use App\Core\Modules\Modules;
use App\Core\Modules\ModulesChanged;
use App\Core\Modules\ModuleState;
use App\Core\Navigation\Navigation;
use App\Core\Privacy\Disclosures;
use App\Core\Security\SecurityReview;
use App\Core\Settings\Settings;
use App\Core\Settings\SettingsChanged;
use App\Core\System\Check;
use App\Core\System\MaintenanceRan;
use App\Media\Models\Media;
use App\Rendering\Api\ApiController;
use App\Rendering\Cache\PageCache;
use App\Rendering\Consent\ConsentController;
use App\Rendering\Consent\ConsentLog;
use App\Rendering\Consent\CookieList;
use App\Rendering\Consent\MeasureController;
use App\Rendering\Consent\Trackers;
use App\Rendering\Consent\Tracking;
use App\Rendering\Http\Controllers\CacheController;
use App\Rendering\Http\Controllers\ConsentSettingsController;
use App\Rendering\Http\Controllers\ElementPreviewController;
use App\Rendering\Http\Controllers\LlmsController;
use App\Rendering\Http\Controllers\PerformanceController;
use App\Rendering\Http\Controllers\PreviewController;
use App\Rendering\Http\Controllers\RedirectController;
use App\Rendering\Http\Controllers\SeoSettingsController;
use App\Rendering\Http\Controllers\SitemapController;
use App\Rendering\Pages\RobotsFile;
use App\Rendering\Pages\SeoHead;
use App\Rendering\Performance\PerformanceCheck;
use App\Rendering\Redirects\NotFoundLog;
use App\Rendering\Redirects\Redirect;
use App\Rendering\Redirects\SystemRedirects;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The public frontend (FRONTEND.md): the top layer. It may use every layer
 * and module below; none of them knows it.
 */
final class RenderingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PageCache::class, fn (): PageCache => new PageCache(self::inWebRoot('cms.page_cache', 'cache')));
        $this->app->bind(RobotsFile::class, fn (): RobotsFile => new RobotsFile(self::inWebRoot('cms.robots_file', 'robots.txt'), $this->app->make(SeoHead::class), $this->app->make(Settings::class)));
    }

    public function boot(EntryExtensions $extensions, Navigation $navigation, Settings $settings, CapabilityRegistry $capabilities): void
    {
        $this->emptyCacheOnChanges();
        // Data is asked of visitors, and no page tells them what happens to it (GDPR 13.).
        $this->callAfterResolving(SecurityReview::class, fn (SecurityReview $review) => $review->extend(function () use ($settings): Check {
            $asking = array_values(array_filter(['forms', 'comments', 'shop'], fn (string $module): bool => $this->app->make(Modules::class)->isEnabled($module)));
            $missing = $asking !== [] && $settings->string('consent.privacy_page') === '' && ! (in_array('shop', $asking, true) && $settings->string('shop.privacy_page') !== '' && $asking === ['shop']);

            return SecurityReview::check('privacy_page', $missing, $missing ? (string) __('system.values.missing') : (string) __('system.values.set'));
        }));
        // What these put into a visitor's browser, for the privacy notice (Disclosures).
        $this->callAfterResolving(CollectionRules::class, fn (CollectionRules $rules) => $rules->addLegalPages('consent.privacy_page'));
        $this->callAfterResolving(Disclosures::class, fn (Disclosures $disclosures) => $disclosures->add(function (): array {
            $tracking = $this->app->make(Tracking::class);
            // What single pages ask consent for (D-166): a YouTube video behind a box, their own scripts.
            $tubes = Entry::query()->where('blocks', 'like', '%"video_url"%')->exists();
            $codes = Entry::query()->where('page', 'like', '%"code"%')->exists();
            // Only what some page really has: a visitor reads this list too.
            $has = fn (string ...$types): bool => Entry::query()->where(function (Builder $entries) use ($types): void {
                foreach ($types as $type) {
                    $entries->orWhere('blocks', 'like', '%"type":"'.$type.'"%')
                        // In a text: the element stands in an attribute there (TextElements).
                        ->orWhere(fn (Builder $texts) => $texts->where('fields', 'like', '%data-element%')->where('fields', 'like', '%&quot;type&quot;:&quot;'.$type.'&quot;%'));
                }
            })->exists();
            $rows = $tracking->rows();

            return array_values(array_filter([
                $tracking->active() || $tubes || $codes ? Disclosures::item('storage', 'consent', 'cms_consent') : null,
                $tracking->ga4() !== '' ? Disclosures::item('storage', 'ga4', '_ga, _ga_*', 'statistics') : null,
                $tracking->gtm() !== '' ? Disclosures::item('service', 'gtm', 'Google Tag Manager', $tracking->gtmCategory() === 'statistics' ? 'statistics' : 'marketing') : null,
                $tracking->pixel() !== '' ? Disclosures::item('storage', 'pixel', '_fbp, _fbc', 'marketing') : null,
                $tracking->measures() ? Disclosures::item('storage', 'measured', 'cms_measured', 'statistics') : null,
                ...array_map(fn (string $key, array $service): array => Disclosures::item('storage', $key, Trackers::ALL[$key]['name'].': '.Trackers::ALL[$key]['cookies'], $service['category']), array_keys($tracking->services()), $tracking->services()),
                // The site's own code, until the site says what is in it.
                $tracking->custom()['code'] !== '' && $rows === [] ? Disclosures::item('service', 'custom', (string) __('disclosures.custom.name'), $tracking->custom()['category']) : null,
                ...array_map(fn (array $row): array => Disclosures::line('storage', $row['name'], $row['purpose'], $row['kept'], $row['category']), $rows),
                $this->app->make(LeadSources::class)->enabled() ? Disclosures::item('storage', 'lead', 'cms_lead, cms_gclid', 'marketing') : null,
                Entry::query()->whereNotNull('password')->exists() ? Disclosures::item('storage', 'password', 'cms_page_*') : null,
                Entry::query()->where('blocks', 'like', '%"conditions"%')->orWhere('page', 'like', '%"conditions"%')->exists() ? Disclosures::item('storage', 'tablet', Visitor::TABLET_COOKIE) : null,
                ! $has('video', 'video-gallery') ? null : Disclosures::item('service', 'video', 'YouTube / Vimeo / TikTok / Facebook / Instagram', 'action'),
                $tubes ? Disclosures::item('service', 'background_video', 'YouTube', 'marketing') : null,
                ! $has('podcast') ? null : Disclosures::item('service', 'podcast', 'Spotify / Apple Podcasts / YouTube', 'action'),
                ! $has('map') ? null : Disclosures::item('service', 'map', 'Google Maps / OpenStreetMap', 'action'),
            ]));
        }));
        $capabilities->register('redirects', ['redirects.manage']);
        $navigation->register('site', 'redirects', 'site.redirects', 'redirects', 'redirects.manage', 136, section: 'marketing');
        // The 404 log keeps 90 days.
        Event::listen(MaintenanceRan::class, fn () => $this->app->make(NotFoundLog::class)->prune());
        // An expired entry's address may lead elsewhere; published again, it is its own (M13.1).
        Event::listen(EntryExpired::class, fn (EntryExpired $event) => $this->app->make(SystemRedirects::class)->expired($event));
        Entry::saved(fn (Entry $entry) => $this->app->make(SystemRedirects::class)->released($entry));
        Event::listen(ListPrefixChanged::class, fn (ListPrefixChanged $event) => $this->app->make(SystemRedirects::class)->listMoved($event));
        // FRONTEND.md 6.: the site's description, share image and logo, and hiding it from search engines.
        $settings->define('seo.description', '');
        $settings->define('seo.image', '');
        $settings->define('seo.logo', '');
        // The icon of the browser tab and of a phone's home screen.
        $settings->define('seo.icon', '');
        $settings->define('seo.hidden', false);
        // AI models may learn from the site (robots.txt); the AI search engines always may read it.
        $settings->define('seo.ai_training', true);
        // /llms.txt: a summary for language models, off unless asked for.
        $settings->define('seo.llms_txt', false);
        $navigation->register('site', 'seo', 'site.seo', 'search', 'settings.general', 135, section: 'marketing');
        // D-095: the measuring codes and the cookie banner; an own code is a developer's.
        foreach (['tracking.ga4', 'tracking.gtm', 'tracking.meta_pixel', 'tracking.custom_code', 'consent.privacy_page'] as $key) {
            $settings->define($key, '');
        }
        $settings->define('tracking.custom_category', 'marketing');
        // A container may hold advertising tags: by default it waits for the marketing consent.
        $settings->define('tracking.gtm_category', 'marketing');
        // Purchases and sent forms, told to the codes above.
        $settings->define('tracking.events', true);
        $settings->define('consent.mode', 'basic');
        $settings->define('consent.always', false);
        $settings->define('consent.texts', []);
        $settings->define('consent.version', 1);
        // The further measuring services (Trackers), and the lines the site adds to the cookie list (D-202).
        $settings->define('tracking.services', []);
        $settings->define('consent.rows', []);
        $this->app->make(Embeds::class)->add(CookieList::KIND, $this->app->make(CookieList::class));
        Event::listen(MaintenanceRan::class, fn () => $this->app->make(ConsentLog::class)->prune());
        $capabilities->register('developer', ['developer.code'], developerOnly: true);
        $navigation->register('site', 'consent', 'site.consent', 'cookie', 'settings.general', 137, section: 'marketing');
        $navigation->register('system', 'cache', 'system.cache', 'zap', 'system.health', 215, section: 'tools');
        $navigation->register('system', 'performance', 'system.performance', 'chart', 'system.health', 216, section: 'tools');
        $this->callAfterResolving(DashboardCards::class, fn (DashboardCards $cards) => $cards->register('performance', 'system.health', 60, function (): ?DashboardCard {
            $checks = PerformanceCheck::query()->latest('created_at')->latest('id')->limit(30)->get()->unique(fn (PerformanceCheck $check): string => "{$check->device}|{$check->path}");

            return $checks->isEmpty() ? null : new DashboardCard(
                (string) __('system.cards.performance'), 'zap', round((float) $checks->avg('score')).' / 100', (string) __('system.cards.performance_note'), route('system.performance', absolute: false),
                array_values($checks->sortBy('score')->take(3)->map(fn (PerformanceCheck $check): array => ['label' => $check->path.' ('.__("system.devices.{$check->device}").')', 'value' => (string) $check->score])->all()),
            );
        }));

        if (! $this->app->routesAreCached()) {
            // Like the pages: no session, no cookie.
            Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
            Route::get('llms.txt', LlmsController::class)->name('llms');
            Route::get(MeasureController::PATH, MeasureController::class)->name('measure');
            Route::get(ConsentController::PATH, [ConsentController::class, 'show'])->name('consent.cookies');
            Route::post(ConsentController::PATH, [ConsentController::class, 'store'])->name('consent.store');
            if ($this->app->make(ModuleState::class)->isModuleEnabled('api')) {
                // The read-only public API (M10.6): with a key, without a session; nothing when the API module is off.
                Route::middleware(RequireApiKey::class)->prefix('api/v1')->name('api.')->controller(ApiController::class)->group(function (): void {
                    Route::match(['GET', 'OPTIONS'], 'types', 'types')->name('types');
                    Route::match(['GET', 'OPTIONS'], 'entries', 'entries')->name('entries');
                    Route::match(['GET', 'OPTIONS'], 'entries/{id}', 'entry')->where('id', '[0-9a-hjkmnp-tv-zA-HJKMNP-TV-Z]{26}')->name('entry');
                    Route::match(['GET', 'OPTIONS'], 'path', 'path')->name('path');
                    Route::match(['GET', 'OPTIONS'], 'terms', 'terms')->name('terms');
                });
            }
            Route::middleware(['web', 'auth'])->prefix(config()->string('cms.admin_path'))->group(function (): void {
                Route::get('preview/{contentType}/{entry}', PreviewController::class)->name('rendering.preview');
                Route::post('preview-element', ElementPreviewController::class)->middleware('can:builder.content')->name('rendering.preview-element');
                Route::middleware('can:settings.general')->group(function (): void {
                    Route::get('site/seo', [SeoSettingsController::class, 'show'])->name('site.seo');
                    Route::put('site/seo', [SeoSettingsController::class, 'update'])->name('site.seo.update');
                    Route::get('site/consent', [ConsentSettingsController::class, 'show'])->name('site.consent');
                    Route::put('site/consent', [ConsentSettingsController::class, 'update'])->name('site.consent.update');
                    Route::get('site/consent/log', [ConsentSettingsController::class, 'log'])->name('site.consent.log');
                });
                Route::middleware('can:redirects.manage')->controller(RedirectController::class)->group(function (): void {
                    Route::get('site/redirects', 'index')->name('site.redirects');
                    Route::post('site/redirects', 'store')->name('site.redirects.store');
                    Route::post('site/redirects/import', 'import')->name('site.redirects.import');
                    Route::put('site/redirects/{redirect}', 'update')->name('site.redirects.update');
                    Route::delete('site/redirects/{redirect}', 'destroy')->name('site.redirects.destroy');
                    Route::delete('site/not-found', 'forget')->name('site.not_found.forget');
                });
                Route::middleware('can:system.health')->group(function (): void {
                    Route::get('system/cache', [CacheController::class, 'show'])->name('system.cache');
                    Route::delete('system/cache', [CacheController::class, 'clear'])->name('system.cache.clear');
                    Route::get('system/performance', [PerformanceController::class, 'show'])->name('system.performance');
                    Route::get('system/performance/address', [PerformanceController::class, 'address'])->name('system.performance.address');
                    Route::post('system/performance', [PerformanceController::class, 'store'])->middleware('throttle:60,1')->name('system.performance.store');
                });
            });
        }

        $extensions->addEditorAction(fn (ContentType $type, Entry $entry, User $user): ?array => $type->public && $user->hasCapability($type->capability('view'))
            ? ['label' => __('public.preview'), 'help' => __('public.preview_help'), 'url' => route('rendering.preview', [$type->key, $entry->id], false), 'icon' => 'eye', 'external' => true]
            : null);
        $extensions->addEditorAction(fn (ContentType $type, Entry $entry, User $user): ?array => $type->public && $entry->status === EntryStatus::Published && ($url = app(PublicUrls::class)->entry($entry)) !== null
            ? ['label' => (string) __('public.view'), 'help' => (string) __('public.view_help'), 'url' => $url, 'icon' => 'external-link', 'external' => true]
            : null);
    }

    /**
     * Any change a page can show empties the whole cache (D-070): content,
     * terms, files, global classes, settings (the design system too),
     * modules, and an update (its migrations run at the end).
     */
    /** The web root is only known when the application runs: in layout "A" it is outside of it. */
    private static function inWebRoot(string $setting, string $name): string
    {
        $configured = config($setting);

        return is_string($configured) ? $configured : public_path($name);
    }

    private function emptyCacheOnChanges(): void
    {
        // After the change is really in the database: until then a visitor would get the old page stored again.
        $clear = function (): void {
            DB::afterCommit(function (): void {
                $this->app->make(PageCache::class)->clear();
                $this->app->make(CookieList::class)->forget();
            });
        };
        // Opening the editor locks the entry: that changes nothing a visitor sees.
        $saved = function (Model $model) use ($clear): void {
            if ($model->wasRecentlyCreated || array_diff(array_keys($model->getChanges()), ['locked_by', 'locked_at', 'updated_at']) !== []) {
                $clear();
            }
        };

        // A rule for a stored page's address must win over the stored file.
        foreach ([Entry::class, Term::class, Media::class, StyleClass::class, Redirect::class, Menu::class] as $model) {
            $model::saved($saved);
            $model::deleted($clear);
        }

        // The author's name stands on the posts.
        User::saved(function (User $user) use ($clear): void {
            if ($user->wasChanged(['name', 'bio', 'avatar', 'avatar_public'])) {
                $clear();
            }
        });
        User::deleted($clear);

        // The system's own bookkeeping (the cron's last run every minute) shows on no page.
        Event::listen(SettingsChanged::class, function (SettingsChanged $event) use ($clear): void {
            if (array_filter($event->keys, fn (string $key): bool => ! str_starts_with($key, 'system.')) !== []) {
                $clear();
            }
        });
        Event::listen([ModulesChanged::class, MigrationsEnded::class, NoPendingMigrations::class, PublicContentChanged::class, Restored::class], $clear);

        // robots.txt follows "hidden from search engines", and is written after every update.
        $robots = function (): void {
            $this->app->make(RobotsFile::class)->write();
        };
        Event::listen(SettingsChanged::class, function (SettingsChanged $event) use ($robots): void {
            if (array_intersect(['seo.hidden', 'seo.ai_training'], $event->keys) !== []) {
                $robots();
            }
        });
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], $robots);
    }
}
