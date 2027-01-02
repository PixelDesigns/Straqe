<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Http\Requests\GeneralSettingsRequest;
use App\Core\Http\Requests\MailSettingsRequest;
use App\Core\Http\Requests\SecuritySettingsRequest;
use App\Core\Mail\MailBrand;
use App\Core\Notifications\TestMail;
use App\Core\Settings\RuntimeConfiguration;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Access is checked by the "can" middleware of the routes. */
class SiteSettingsController
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ActivityLogger $log,
        private readonly RuntimeConfiguration $configuration,
    ) {}

    public function general(): Response
    {
        return Inertia::render('site/General', [
            'values' => [
                'name' => $this->settings->string('site.name'),
                'locale' => $this->settings->string('site.locale'),
                'timezone' => $this->settings->string('site.timezone'),
                'date_format' => $this->settings->string('site.date_format'),
                'icon' => $this->settings->string('admin.icon'),
            ],
            'locales' => SiteOptions::locales(),
            'timezones' => SiteOptions::timezones(),
            'dateFormats' => SiteOptions::DATE_FORMATS,
        ]);
    }

    public function updateGeneral(GeneralSettingsRequest $request): RedirectResponse
    {
        return $this->save('general', [
            'site.name' => $request->string('name')->toString(),
            'site.locale' => $request->string('locale')->toString(),
            'site.timezone' => $request->string('timezone')->toString(),
            'site.date_format' => $request->string('date_format')->toString(),
            'admin.icon' => $request->string('icon')->trim()->toString(),
        ]);
    }

    public function mail(): Response
    {
        return Inertia::render('site/Mail', [
            'values' => [
                'host' => $this->settings->string('mail.host'),
                'port' => $this->settings->integer('mail.port'),
                'encryption' => $this->settings->string('mail.encryption'),
                'username' => $this->settings->string('mail.username'),
                'from_address' => $this->settings->string('mail.from_address'),
                'from_name' => $this->settings->string('mail.from_name'),
            ],
            // The password itself never leaves the server.
            'hasPassword' => $this->settings->string('mail.password') !== '',
            'look' => [
                'brand_color' => $this->settings->string('mail.brand_color') ?: MailBrand::DEFAULT_COLOR,
                'logo' => $this->settings->string('mail.logo'),
                'footer' => $this->settings->string('mail.footer'),
            ],
            'configured' => $this->configuration->mailIsConfigured(),
        ]);
    }

    public function updateMail(MailSettingsRequest $request): RedirectResponse
    {
        $values = [
            'mail.host' => $request->string('host')->toString(),
            'mail.port' => $request->integer('port'),
            'mail.encryption' => $request->string('encryption')->toString(),
            'mail.username' => $request->string('username')->toString(),
            'mail.from_address' => $request->string('from_address')->toString(),
            'mail.from_name' => $request->string('from_name')->toString(),
        ];

        // Empty means "keep the saved one". But never hand the saved password
        // to another server: a changed host or user needs it typed again.
        if ($request->filled('password')) {
            $values['mail.password'] = $request->string('password')->toString();
        } elseif (
            $values['mail.host'] !== $this->settings->string('mail.host')
            || $values['mail.username'] !== $this->settings->string('mail.username')
        ) {
            $values['mail.password'] = null;
        }

        return $this->save('mail', $values);
    }

    /** The look shared by every mail: logo, button colour, footer. */
    public function updateMailLook(Request $request): RedirectResponse
    {
        $request->validate([
            'brand_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // A picked image of the media library, or any web address of an image.
            'logo' => ['nullable', 'string', 'max:1000', 'regex:~^(/|https?://)~i'],
            'footer' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->save('mail_look', [
            'mail.brand_color' => strtolower($request->string('brand_color')->toString()),
            'mail.logo' => $request->string('logo')->trim()->toString(),
            'mail.footer' => $request->string('footer')->trim()->toString(),
        ]);
    }

    /** A sample mail in the shared look, for the preview frame. */
    public function previewMail(): \Illuminate\Http\Response
    {
        // A sample with a button, so the colour shows too.
        $html = (string) (new TestMail)->toMail()
            ->action(__('core.mail.preview_button'), rtrim(config()->string('app.url'), '/').'/')
            ->line(__('core.mail.preview_text'))
            ->render();

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Security-Policy', "default-src 'none'; img-src * data:; style-src 'unsafe-inline'");
    }

    public function testMail(Request $request): RedirectResponse
    {
        $user = $request->user() ?? abort(401);

        try {
            $user->notifyNow(new TestMail);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return back()->withErrors(['test' => __('core.test_mail_failed', [
                'error' => Str::limit($exception->getMessage(), 300),
            ])]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.test_mail_sent', ['email' => $user->email])]);

        return back();
    }

    public function security(): Response
    {
        return Inertia::render('site/Security', [
            'values' => [
                'session_lifetime' => $this->settings->integer('security.session_lifetime'),
                'log_retention_days' => $this->settings->integer('log.retention_days'),
            ],
        ]);
    }

    public function updateSecurity(SecuritySettingsRequest $request): RedirectResponse
    {
        return $this->save('security', [
            'security.session_lifetime' => $request->integer('session_lifetime'),
            'log.retention_days' => $request->integer('log_retention_days'),
        ]);
    }

    /** @param array<string, mixed> $values */
    private function save(string $section, array $values): RedirectResponse
    {
        $this->settings->set($values);
        // Only the section goes to the log, never the values.
        $this->log->log('settings.updated', meta: ['section' => $section]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
