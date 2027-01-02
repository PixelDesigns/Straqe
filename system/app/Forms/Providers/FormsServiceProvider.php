<?php

declare(strict_types=1);

namespace App\Forms\Providers;

use App\Content\Embeds\Embeds;
use App\Content\Views\ModulePage;
use App\Content\Views\ModulePages;
use App\Core\Access\CapabilityRegistry;
use App\Core\Backup\BackupFolders;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Modules\Modules;
use App\Core\Navigation\Navigation;
use App\Core\Payments\Payments;
use App\Core\Privacy\Disclosures;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Forms\Captcha;
use App\Forms\FormDefinition;
use App\Forms\FormEmbed;
use App\Forms\FormFiles;
use App\Forms\FormPayments;
use App\Forms\Models\Submission;
use App\Forms\Newsletter\Newsletters;
use App\Forms\Shop\ShopNewsletter;
use App\Forms\SubmissionData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/** The Forms module (MENUS-FORMS.md 4.). Switched off, the forms and their sends stay, unseen. */
class FormsServiceProvider extends ServiceProvider
{
    public function boot(Embeds $embeds, CapabilityRegistry $capabilities, Navigation $navigation, Settings $settings): void
    {
        // The files sent with the forms go into a backup (M14).
        $this->callAfterResolving(BackupFolders::class, fn (BackupFolders $folders) => $folders->add('form-uploads', storage_path('app/private/'.FormFiles::FOLDER), [...FormDefinition::FILE_TYPES, 'jpeg']));
        // The keys of the newsletter services, encrypted (D-086).
        foreach (array_keys(Newsletters::PROVIDERS) as $provider) {
            $settings->define(Newsletters::setting($provider), '', encrypted: true, autoload: false);
        }

        $settings->define(ShopNewsletter::SETTING, ['provider' => '', 'list' => '']);
        $settings->define('captcha.provider', '');
        $settings->define('captcha.site_key', '');
        $settings->define('captcha.secret', '', encrypted: true, autoload: false);
        $settings->define('captcha.score', 0.5);

        $navigation->register('site', 'newsletter_captcha', 'forms.integrations', 'plug', 'settings.general', 140, section: 'integrations');
        $capabilities->register('forms', ['forms.manage', 'forms.submissions']);
        $navigation->register('content', 'forms', 'forms.index', 'clipboard-list', 'forms.submissions', 950);
        // The sends are personal data: found, exported, erased and purged with the privacy tools.
        $this->callAfterResolving(Disclosures::class, fn (Disclosures $disclosures) => $disclosures->add(fn (): array => [
            ...(($captcha = $this->app->make(Captcha::class)->provider()) === '' ? [] : [Disclosures::item('service', 'captcha', match ($captcha) {
                'turnstile' => 'Cloudflare Turnstile',
                'hcaptcha' => 'hCaptcha',
                default => 'Google reCAPTCHA',
            }, 'action')]),
            ...array_map(fn (string $gateway): array => Disclosures::item('service', 'payment', ucfirst($gateway), 'contract'), $this->app->make(FormPayments::class)->used()),
            ...array_map(fn (string $provider): array => Disclosures::item('service', 'newsletter', ucfirst($provider), 'action'), $this->app->make(Newsletters::class)->configured()),
        ]));
        $this->app->make(PersonalData::class)->register('forms', fn (): SubmissionData => $this->app->make(SubmissionData::class), months: 24);
        // Paying inside a form (D-148).
        $this->callAfterResolving(Payments::class, fn (Payments $payments) => $payments->register(FormPayments::TYPE, fn (): FormPayments => $this->app->make(FormPayments::class)));
        $this->app->make(ModulePages::class)->add(FormPayments::PATH, fn (Request $request, string $rest): ModulePage|Response|null => $this->app->make(FormPayments::class)->show($request, $rest));
        // The builder's Form element shows them; a visitor's send goes to the page it came from.
        $embeds->add(FormEmbed::KIND, $this->app->make(FormEmbed::class));

        $this->callAfterResolving(DashboardCards::class, fn (DashboardCards $cards) => $cards->register('forms', 'forms.submissions', 20, function (): DashboardCard {
            $unread = Submission::query()->with('form:id,name')->whereNull('read_at')->latest('created_at')->latest('id');

            return new DashboardCard((string) __('forms.card.title'), 'clipboard-list', (string) (clone $unread)->count(), (string) __('forms.card.note'), route('forms.index', absolute: false),
                array_values($unread->limit(3)->get()->map(fn (Submission $submission): array => [
                    'label' => $submission->form->name,
                    'value' => (string) $submission->created_at->diffForHumans(),
                    'url' => route('forms.submissions.show', $submission->id, false),
                ])->all()));
        }));

        // The newsletter at the registration of the shop, only while the shop is on.
        if ($this->app->make(Modules::class)->isEnabled('shop')) {
            $this->app->make(ShopNewsletter::class)->boot();
        }

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/forms.php'));
        }
    }
}
