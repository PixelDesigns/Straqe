<?php

declare(strict_types=1);

namespace App\Core\Providers;

use App\Core\Access\CapabilityRegistry;
use App\Core\Access\SignedIn;
use App\Core\Backup\BackupFolders;
use App\Core\Backup\BackupPassword;
use App\Core\Backup\Destinations\FtpDestination;
use App\Core\Backup\Destinations\S3Destination;
use App\Core\Backup\Restored;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Http\Controllers\BackupController;
use App\Core\Http\Controllers\PaymentController;
use App\Core\Install\EnvironmentFile;
use App\Core\Install\FirstLogin;
use App\Core\Install\Installation;
use App\Core\Install\InstallCode;
use App\Core\Language\AdminLanguage;
use App\Core\Leads\LeadReport;
use App\Core\Leads\LeadSources;
use App\Core\Listeners\RecordAuthenticationActivity;
use App\Core\Models\User;
use App\Core\Modules\ModuleOffers;
use App\Core\Modules\ModuleState;
use App\Core\Navigation\Navigation;
use App\Core\Payments\Gateways;
use App\Core\Payments\Payments;
use App\Core\Privacy\Disclosures;
use App\Core\Privacy\ErasureLedger;
use App\Core\Privacy\PersonalData;
use App\Core\Security\AccountAlerts;
use App\Core\Security\AdminWatch;
use App\Core\Security\SecurityReview;
use App\Core\Settings\RuntimeConfiguration;
use App\Core\Settings\Settings;
use App\Core\System\Check;
use App\Core\System\CheckStatus;
use App\Core\System\Layout;
use App\Core\System\MaintenanceRan;
use App\Core\System\MinutePassed;
use App\Core\System\SystemHealth;
use App\Core\Update\Releases;
use App\Core\Users\Avatars;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // What a backup takes (M14): each layer adds its own folders; the site's definitions are the core's.
        $this->app->singleton(BackupFolders::class, function (): BackupFolders {
            $folders = new BackupFolders;
            $folders->add(Avatars::FOLDER, Avatars::folder(), ['webp', 'jpg']);
            $folders->add('site', Layout::path(config()->string('cms.site_path')));

            return $folders;
        });
        $this->app->singleton(ModuleOffers::class);
        $this->app->singleton(ModuleState::class, fn (): ModuleState => new ModuleState(
            config()->string('cms.modules_file'),
            config('cms.optional_modules') === true ? [] : array_keys(array_filter(config()->array('modules', []), fn (mixed $module): bool => is_array($module) && ($module['optional'] ?? false) === true)),
        ));
        $publicPath = config('cms.public_path');

        if (is_string($publicPath) && $publicPath !== '') {
            $this->app->usePublicPath($publicPath);
        }

        $this->app->singleton(CapabilityRegistry::class);
        $this->app->singleton(Navigation::class);
        $this->app->singleton(SignedIn::class);
        $this->app->singleton(PersonalData::class);
        $this->app->singleton(SystemHealth::class);
        $this->app->singleton(SecurityReview::class);
        $this->app->singleton(Disclosures::class);
        $this->app->singleton(ErasureLedger::class, fn (): ErasureLedger => new ErasureLedger(config()->string('cms.erasure_ledger')));
        // A backup made before somebody was erased holds them still: after a restore the erasures are done again.
        Event::listen(Restored::class, fn () => $this->app->make(ErasureLedger::class)->replay(fn (string $email): array => $this->app->make(PersonalData::class)->erase($email, record: false)));
        Event::listen(MaintenanceRan::class, fn () => $this->app->make(ErasureLedger::class)->prune());
        $this->app->singleton(DashboardCards::class);
        $this->app->singleton(Payments::class);
        $this->app->singleton(Settings::class, fn (): Settings => new Settings(
            Cache::store(config()->string('cms.settings_cache_store')),
        ));

        $this->app->bind(Installation::class, fn (): Installation => new Installation(config()->string('cms.installed_file')));
        $this->app->bind(FirstLogin::class, fn (): FirstLogin => new FirstLogin(dirname(config()->string('cms.installed_file')).'/first-login.json'));
        $this->app->bind(Migrator::class, fn (Application $app): Migrator => $app->make('migrator'));
        $this->app->bind(InstallCode::class, fn (): InstallCode => new InstallCode(config()->string('cms.install_code_file')));
        $this->app->bind(EnvironmentFile::class, fn (): EnvironmentFile => new EnvironmentFile($this->app->environmentFilePath()));

        $this->useFilesUntilInstalled();
    }

    public function boot(Settings $settings, CapabilityRegistry $capabilities, Navigation $navigation): void
    {
        // What the web gets from the program is in public/assets (vite.config.ts says the same).
        Vite::useBuildDirectory('assets/admin');

        // How a restore goes (M14.2): outside every middleware group, it must answer while the database changes.
        if (! $this->app->routesAreCached()) {
            Route::get(config()->string('cms.admin_path').'/system/restore/{token}', [BackupController::class, 'status'])
                ->where('token', '[A-Za-z0-9]{40}')->name('system.restore.status');
        }

        // From the servers of the payment providers: no session, no CSRF token (D-147).
        if (! $this->app->routesAreCached()) {
            Route::post('fizetes-ertesites/{gateway}', [PaymentController::class, 'notify'])->whereIn('gateway', array_keys(Gateways::ALL))->name(Payments::NOTIFY_ROUTE);
        }

        Event::listen(fn (MinutePassed $event) => $this->app->make(Payments::class)->sweep());

        $this->configureDefaults();
        $this->configureProxies();
        $this->defineSettings($settings);
        // Account alerts (M11.3): accounts with full rights made or changed.
        User::created(fn (User $user) => $this->app->make(AccountAlerts::class)->created($user));
        User::updated(fn (User $user) => $this->app->make(AccountAlerts::class)->updated($user));
        // What the system does itself is known; the rest is told at night (D-124).
        User::created(fn (User $user) => $this->app->make(AdminWatch::class)->remember($user));
        User::updated(fn (User $user) => $this->app->make(AdminWatch::class)->remember($user));
        User::deleted(fn (User $user) => $this->app->make(AdminWatch::class)->forget($user));
        $this->registerCapabilities($capabilities);
        $this->callAfterResolving(DashboardCards::class, $this->registerCards(...));
        $this->registerNavigation($navigation);

        Gate::before(fn (User $user, string $ability): ?bool => $capabilities->has($ability)
            ? $user->hasCapability($ability)
            : null);

        Event::subscribe(RecordAuthenticationActivity::class);

        if ($this->app->make(Installation::class)->isInstalled()) {
            $this->app->make(RuntimeConfiguration::class)->apply();
            // Until the admin or a page says otherwise (D-127): cron, the queue, a visitor's form.
            $this->app->setLocale($this->app->make(AdminLanguage::class)->ofVisitors());
        }
    }

    /** The installer runs before there is a database. */
    private function useFilesUntilInstalled(): void
    {
        if ($this->app->make(Installation::class)->isInstalled()) {
            return;
        }

        config([
            'session.driver' => 'file',
            'cache.default' => 'file',
            'queue.default' => 'sync',
        ]);
    }

    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(12)->uncompromised()
            : Password::min(12));
    }

    private function defineSettings(Settings $settings): void
    {
        $settings->define('site.name', config('app.name'));
        $settings->define('site.locale', 'hu');
        $settings->define('site.timezone', 'Europe/Budapest');
        $settings->define('site.date_format', 'numeric');
        // The square icon of the admin: its menu and its browser tab. Empty: the built-in one.
        $settings->define('admin.icon', '');
        $settings->define(ModuleOffers::HIDDEN, []);
        // Where the leads come from (D-123); it needs marketing consent.
        $settings->define('leads.enabled', false);
        $settings->define('leads.conversion', '');

        $settings->define('mail.host', '');
        $settings->define('mail.port', 465);
        $settings->define('mail.encryption', 'tls');
        $settings->define('mail.username', '');
        $settings->define('mail.password', encrypted: true);
        $settings->define('mail.from_address', '');
        $settings->define('mail.from_name', '');
        // The look of every outgoing mail (MailBrand).
        $settings->define('mail.brand_color', '#2f2f2f');
        $settings->define('mail.logo', '');
        $settings->define('mail.footer', '');
        // GA4 on the dashboard (D-096): the property and the service account's key.
        $settings->define('analytics.property_id', '');
        $settings->define('analytics.credentials', '', encrypted: true, autoload: false);
        // The social profiles (M10.3): [{network, url}], in their order.
        $settings->define('social.profiles', []);

        // The accounts at the online payment providers (D-147).
        Gateways::define($settings);

        Releases::define($settings);
        $settings->define('security.session_lifetime', 120);
        $settings->define(AdminWatch::SETTING, encrypted: true, autoload: false);
        // Two years; the IP address goes after 90 days (M10.4).
        $settings->define('log.retention_days', 730);
        // Backups (M14): off, daily or weekly, and how many of the scheduled ones stay.
        $settings->define('system.exposed', '');
        $settings->define('backup.schedule', 'daily');
        $settings->define('backup.keep', 7);
        $settings->define(BackupPassword::SETTING, '', encrypted: true, autoload: false);
        // Copies elsewhere (M14.3); the secrets encrypted, never sent back to the browser.
        $settings->define(S3Destination::SETTING, []);
        $settings->define(S3Destination::SECRET, '', encrypted: true, autoload: false);
        $settings->define(FtpDestination::SETTING, []);
        $settings->define(FtpDestination::PASSWORD, '', encrypted: true, autoload: false);
        $settings->define(FtpDestination::KEY, '', encrypted: true, autoload: false);

        // Google Drive and Dropbox (M14.4): the client of this site, and the right the person gave.
        foreach (['google', 'dropbox'] as $cloud) {
            $settings->define("backup.{$cloud}", []);
            $settings->define("backup.{$cloud}_secret", '', encrypted: true, autoload: false);
            $settings->define("backup.{$cloud}_token", '', encrypted: true, autoload: false);
        }

        // Written by the scheduler, so kept out of the autoloaded set.
        $settings->define('system.cron_last_run', autoload: false);
        $settings->define('system.maintenance_last_day', '', autoload: false);
        $settings->define('system.disk_usage', 0, autoload: false);
    }

    /**
     * Behind Cloudflare or another proxy the visitor's address comes in a
     * header. Only the proxies named in .env are believed: anybody can send
     * the header. On an https site the sign-in cookie never goes over http.
     */
    private function configureProxies(): void
    {
        $proxies = array_values(array_filter(array_map(trim(...), explode(',', config()->string('cms.trusted_proxies')))));

        if ($proxies !== []) {
            TrustProxies::at($proxies);
            // The visitor's address and https, nothing else: a host passed on is anybody's word.
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }

        if (config('session.secure') === null && str_starts_with(config()->string('app.url'), 'https://')) {
            config(['session.secure' => true]);
        }
    }

    private function registerCapabilities(CapabilityRegistry $capabilities): void
    {
        $capabilities->register('users', ['users.view', 'users.invite', 'users.edit', 'users.delete']);
        $capabilities->register('settings', ['settings.general', 'settings.mail', 'settings.system']);
        $capabilities->register('system', ['system.health', 'system.logs']);
        $capabilities->register('backups', ['backups.manage']);
        $capabilities->register('analytics', ['analytics.view']);
        $capabilities->register('privacy', ['privacy.manage']);
        $capabilities->register('developer', ['developer.roles', 'developer.fields', 'developer.schema', 'developer.builder', 'developer.modules', 'system.update', 'backups.restore'], developerOnly: true);
    }

    private function registerNavigation(Navigation $navigation): void
    {
        $navigation->register('content', 'dashboard', 'dashboard', 'dashboard', null, 10);
        $navigation->register('site', 'analytics', 'site.analytics', 'chart', 'settings.general', 138, section: 'marketing');
        $navigation->register('site', 'social', 'site.social', 'share', 'settings.general', 139, section: 'marketing');
        $navigation->register('site', 'leads', 'site.leads', 'chart', 'settings.general', 140, section: 'marketing');
        $navigation->register('site', 'privacy', 'site.privacy', 'privacy', 'privacy.manage', 141, section: 'settings');
        $navigation->section('users', 'site', 'users', 'users', 110);
        $navigation->register('site', 'all_users', 'users.index', 'users', 'users.view', 110, section: 'users');
        $navigation->register('site', 'roles', 'roles.index', 'roles', 'developer.roles', 120, section: 'users');
        $navigation->register('site', 'access', 'access', 'security', 'users.edit', 125, section: 'users');

        // Every settings page of every domain goes here (WordPress: Settings).
        $navigation->section('settings', 'site', 'settings', 'settings', 130);
        // Search engines, measuring and social (D-103).
        $navigation->section('marketing', 'site', 'marketing', 'search', 126);
        $navigation->section('integrations', 'site', 'integrations', 'plug', 135);
        $navigation->register('site', 'payments', 'site.payments', 'card', 'settings.general', 138, section: 'integrations');
        // The system group is two submenus (D-105): the tools of looking after the site, and the developer's.
        $navigation->section('tools', 'system', 'tools', 'wrench', 205);
        $navigation->section('developer', 'system', 'developer', 'blocks', 240);
        $navigation->register('site', 'general', 'site.general', 'settings', 'settings.general', 130, section: 'settings');
        $navigation->register('site', 'mail', 'site.mail', 'mail', 'settings.mail', 140, section: 'settings');
        $navigation->register('site', 'security', 'site.security', 'security', 'settings.system', 150, section: 'settings');
        $navigation->register('system', 'health', 'system.health', 'health', 'system.health', 210, section: 'tools');
        $navigation->register('system', 'log', 'system.log', 'log', 'system.logs', 220, section: 'tools');
        $navigation->register('system', 'jobs', 'system.jobs', 'jobs', 'system.health', 225, section: 'tools');
        $navigation->register('system', 'update', 'system.update', 'update', 'system.update', 230, section: 'tools');
        $navigation->register('system', 'backups', 'system.backups', 'archive', 'backups.manage', 228, section: 'tools');
        $navigation->register('system', 'modules', 'system.modules', 'blocks', 'developer.modules', 235, section: 'developer');
    }

    /** Leads and the security look; the modules add theirs (D-124). */
    private function registerCards(DashboardCards $cards): void
    {
        $cards->register('leads', 'settings.general', 50, function (): ?DashboardCard {
            if (! $this->app->make(LeadSources::class)->enabled()) {
                return null;
            }

            $report = $this->app->make(LeadReport::class)->summary(now()->subDays(30));

            return new DashboardCard((string) __('core.nav.leads'), 'chart', (string) $report['total'], (string) __('system.cards.leads_note'), route('site.leads', absolute: false),
                array_map(fn (array $row): array => ['label' => (string) __("system.channels.{$row['channel']}"), 'value' => (string) ($row['forms'] + $row['orders'])], array_slice($report['channels'], 0, 3)));
        });
        $cards->register('security', 'users.edit', 70, function (): ?DashboardCard {
            $checks = array_values(array_filter($this->app->make(SecurityReview::class)->checks(), fn (Check $check): bool => $check->status !== CheckStatus::Ok));

            return $checks === [] ? null : new DashboardCard((string) __('system.cards.security'), 'security', (string) count($checks), (string) __('system.cards.security_note'), route('access', absolute: false),
                array_map(fn (Check $check): array => ['label' => (string) __("system.checks.{$check->key}"), 'value' => ''], array_slice($checks, 0, 3)));
        });
    }
}
