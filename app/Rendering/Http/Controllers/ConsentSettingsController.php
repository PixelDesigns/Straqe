<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Rendering\Consent\Tracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Cookies and tracking (D-095): the measuring codes, the banner's
 * texts by language and the privacy notice. The own code is a developer's.
 */
final readonly class ConsentSettingsController
{
    public function show(Request $request, Settings $settings, Locales $locales): Response
    {
        $texts = $settings->get('consent.texts');
        $privacy = $settings->string('consent.privacy_page');
        $page = $privacy === '' ? null : Entry::query()->find($privacy, ['id', 'title', 'type']);

        return Inertia::render('site/Consent', [
            'values' => [
                'ga4' => $settings->string('tracking.ga4'),
                'gtm' => $settings->string('tracking.gtm'),
                'meta_pixel' => $settings->string('tracking.meta_pixel'),
                'mode' => app(Tracking::class)->mode(),
                'events' => $settings->get('tracking.events') === true,
                'always' => $settings->get('consent.always') === true,
                'custom_code' => $settings->string('tracking.custom_code'),
                'custom_category' => app(Tracking::class)->custom()['category'],
                'gtm_category' => app(Tracking::class)->gtmCategory(),
                'privacy_page' => $page?->id,
                'texts' => (object) (is_array($texts) ? $texts : []),
            ],
            'privacyPage' => $page === null ? null : ['id' => $page->id, 'title' => $page->title, 'type' => $page->type],
            'languages' => $locales->options(),
            // The default texts of each language, as placeholders.
            'defaults' => (object) collect($locales->all())->mapWithKeys(fn (string $locale): array => [$locale => [
                'title' => __('public.consent_title', locale: $locale),
                'text' => __('public.consent_text', locale: $locale),
            ]])->all(),
            'canCode' => $this->user($request)->hasCapability('developer.code'),
        ]);
    }

    public function update(Request $request, Settings $settings, Locales $locales, ActivityLogger $log): RedirectResponse
    {
        $request->validate([
            'ga4' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{4,20}$/i'],
            'gtm' => ['nullable', 'string', 'regex:/^GTM-[A-Z0-9]{4,12}$/i'],
            'meta_pixel' => ['nullable', 'string', 'regex:/^\d{6,20}$/'],
            'mode' => ['required', 'in:'.implode(',', Tracking::MODES)],
            'events' => ['boolean'],
            'always' => ['boolean'],
            'custom_code' => ['nullable', 'string', 'max:20000'],
            'custom_category' => ['required', 'in:'.implode(',', Tracking::CATEGORIES)],
            'gtm_category' => ['nullable', 'in:any,'.implode(',', Tracking::CATEGORIES)],
            'privacy_page' => ['nullable', 'ulid'],
            'texts' => ['array'],
            'texts.*.title' => ['nullable', 'string', 'max:120'],
            'texts.*.text' => ['nullable', 'string', 'max:1000'],
        ]);

        $texts = [];

        foreach ($locales->all() as $locale) {
            $title = trim((string) $request->input("texts.{$locale}.title", ''));
            $text = trim((string) $request->input("texts.{$locale}.text", ''));

            if ($title !== '' || $text !== '') {
                $texts[$locale] = ['title' => $title, 'text' => $text];
            }
        }

        $values = [
            'tracking.ga4' => strtoupper(trim((string) $request->input('ga4', ''))),
            'tracking.meta_pixel' => trim((string) $request->input('meta_pixel', '')),
            'consent.mode' => $request->string('mode')->toString(),
            'tracking.events' => $request->boolean('events', $settings->get('tracking.events') === true),
            'consent.always' => $request->boolean('always'),
            'consent.privacy_page' => $request->filled('privacy_page') && Entry::query()->whereKey($request->string('privacy_page')->toString())->exists() ? $request->string('privacy_page')->toString() : '',
            'consent.texts' => $texts,
            'tracking.custom_category' => $request->string('custom_category')->toString(),
            // Not sent: it stays as it was (marketing, until somebody changes it).
            'tracking.gtm_category' => $request->string('gtm_category')->toString() ?: app(Tracking::class)->gtmCategory(),
        ];

        // Script that runs on every page: only a developer may set it. A Tag
        // Manager container can hold any script too, so it is the same.
        if ($this->user($request)->hasCapability('developer.code')) {
            $values['tracking.gtm'] = strtoupper(trim((string) $request->input('gtm', '')));
            $values['tracking.custom_code'] = trim((string) $request->input('custom_code', ''));
        }

        // Anything the visitor agreed to may have changed: they are asked again.
        $before = array_map(fn (string $key): mixed => $settings->get($key), array_keys($values));

        if ($before !== array_values($values)) {
            $values['consent.version'] = app(Tracking::class)->version() + 1;
        }

        $settings->set($values);
        $log->log('settings.updated', meta: ['section' => 'consent']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
