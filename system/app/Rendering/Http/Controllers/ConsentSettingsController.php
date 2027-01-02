<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Rendering\Consent\ConsentLog;
use App\Rendering\Consent\Trackers;
use App\Rendering\Consent\Tracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
                'services' => (object) array_map(fn (string $key): array => app(Tracking::class)->services()[$key] ?? ['id' => '', 'category' => Trackers::ALL[$key]['categories'][0]], array_combine(array_keys(Trackers::ALL), array_keys(Trackers::ALL))),
                'rows' => array_map(fn (array $row): array => [...$row, 'purpose' => (object) $row['purpose'], 'kept' => (object) $row['kept']], Value::rows($settings->get('consent.rows'))),
            ],
            'services' => array_map(fn (string $key): array => ['key' => $key, 'name' => Trackers::ALL[$key]['name'], 'categories' => Trackers::ALL[$key]['categories']], array_keys(Trackers::ALL)),
            'choices' => app(ConsentLog::class)->counts(now()->subDays(30)),
            'kept' => ConsentLog::KEPT_MONTHS,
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
            'rows' => ['array', 'max:40'],
            'rows.*.name' => ['required', 'string', 'max:200'],
            'rows.*.category' => ['required', 'in:necessary,'.implode(',', Tracking::CATEGORIES)],
            'rows.*.purpose' => ['array'],
            'rows.*.purpose.*' => ['nullable', 'string', 'max:500'],
            'rows.*.kept' => ['array'],
            'rows.*.kept.*' => ['nullable', 'string', 'max:100'],
            'services' => ['array'],
            ...collect(Trackers::ALL)->mapWithKeys(fn (array $service, string $key): array => [
                "services.{$key}.id" => ['nullable', 'string', 'regex:'.$service['pattern']],
                "services.{$key}.category" => ['nullable', 'in:'.implode(',', $service['categories'])],
            ])->all(),
        ], attributes: array_map(fn (array $service): string => $service['name'], array_combine(array_map(fn (string $key): string => "services.{$key}.id", array_keys(Trackers::ALL)), Trackers::ALL)));

        $texts = [];

        foreach ($locales->all() as $locale) {
            $title = trim(Value::string($request->input("texts.{$locale}.title", '')));
            $text = trim(Value::string($request->input("texts.{$locale}.text", '')));

            if ($title !== '' || $text !== '') {
                $texts[$locale] = ['title' => $title, 'text' => $text];
            }
        }

        $values = [
            'tracking.ga4' => strtoupper(trim(Value::string($request->input('ga4', '')))),
            'tracking.meta_pixel' => trim(Value::string($request->input('meta_pixel', ''))),
            'consent.mode' => $request->string('mode')->toString(),
            'tracking.events' => $request->boolean('events', $settings->get('tracking.events') === true),
            'consent.always' => $request->boolean('always'),
            'consent.privacy_page' => $request->filled('privacy_page') && Entry::query()->whereKey($request->string('privacy_page')->toString())->exists() ? $request->string('privacy_page')->toString() : '',
            'consent.texts' => $texts,
            'tracking.custom_category' => $request->string('custom_category')->toString(),
            // Not sent: it stays as it was (marketing, until somebody changes it).
            'tracking.gtm_category' => $request->string('gtm_category')->toString() ?: app(Tracking::class)->gtmCategory(),
        ];

        // Not sent: they stay as they were.
        if ($request->has('services')) {
            $values['tracking.services'] = Trackers::from($request->input('services'));
        }

        if ($request->has('rows')) {
            $words = fn (mixed $given): array => array_filter(array_map(fn (string $locale): string => trim(Value::string(data_get($given, $locale, ''))), array_combine($locales->all(), $locales->all())), fn (string $text): bool => $text !== '');
            $values['consent.rows'] = array_map(fn (array $row): array => [
                'name' => trim(Value::string($row['name'])), 'category' => $row['category'], 'purpose' => $words($row['purpose'] ?? []), 'kept' => $words($row['kept'] ?? []),
            ], Value::rows($request->input('rows')));
        }

        // Script that runs on every page: only a developer may set it. A Tag
        // Manager container can hold any script too, so it is the same.
        if ($this->user($request)->hasCapability('developer.code')) {
            $values['tracking.gtm'] = strtoupper(trim(Value::string($request->input('gtm', ''))));
            $values['tracking.custom_code'] = trim(Value::string($request->input('custom_code', '')));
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

    /** The proof of the consents, for an authority or a visitor who asks. */
    public function log(ConsentLog $consents, ActivityLogger $log): StreamedResponse
    {
        $log->log('consent.exported');

        return $consents->csv();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
