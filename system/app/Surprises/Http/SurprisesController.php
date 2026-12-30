<?php

declare(strict_types=1);

namespace App\Surprises\Http;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use App\Surprises\Surprises;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Surprises (D-184). */
final readonly class SurprisesController
{
    public function show(Surprises $surprises, Locales $locales): Response
    {
        return Inertia::render('site/Surprises', [
            'values' => [
                'source' => $surprises->source(),
                'tab' => $surprises->tab(),
                'secret' => $surprises->secret(),
                'done' => $surprises->done(),
            ],
            'languages' => $locales->options(),
            // The texts of each language where nothing is written, as placeholders.
            'defaults' => (object) collect($locales->all())->mapWithKeys(fn (string $locale): array => [$locale => [
                'away' => __('public.surprises.away', locale: $locale),
                'cart' => __('public.surprises.cart', locale: $locale),
                'found' => __('public.surprises.found', locale: $locale),
            ]])->all(),
            'hasShop' => $surprises->hasShop(),
            'popups' => $surprises->hasPopups() ? $this->popups($locales) : null,
        ]);
    }

    public function update(SurprisesRequest $request, Settings $settings, Locales $locales, ActivityLogger $log): RedirectResponse
    {
        $texts = fn (string $key): string => trim($request->string($key)->toString());
        $settings->set([
            Surprises::SOURCE => ['on' => $request->boolean('source.on'), 'text' => $request->string('source.text')->toString()],
            Surprises::TAB => [
                'on' => $request->boolean('tab.on'),
                'when' => $texts('tab.when'),
                'texts' => collect($locales->all())->mapWithKeys(fn (string $locale): array => [$locale => ['away' => $texts("tab.texts.{$locale}.away"), 'cart' => $texts("tab.texts.{$locale}.cart")]])->all(),
            ],
            Surprises::SECRET => [
                'on' => $request->boolean('secret.on'),
                'by' => $texts('secret.by'),
                'word' => $texts('secret.word'),
                'confetti' => $request->boolean('secret.confetti'),
                'popup' => $texts('secret.popup'),
                'texts' => collect($locales->all())->mapWithKeys(fn (string $locale): array => [$locale => $texts("secret.texts.{$locale}")])->all(),
            ],
            Surprises::DONE => $request->boolean('done'),
        ]);
        $log->log('settings.updated', meta: ['section' => 'surprises']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    /** @return list<array{id: string, title: string, published: bool, by_itself: bool}> */
    private function popups(Locales $locales): array
    {
        return array_values(Entry::query()->where('type', Surprises::POPUP)->where('locale', $locales->default())->whereNot('status', EntryStatus::Trash)
            ->orderBy('title')->get(['id', 'title', 'status', 'fields'])
            ->map(fn (Entry $popup): array => [
                'id' => $popup->id,
                'title' => $popup->title,
                'published' => $popup->status === EntryStatus::Published,
                // It would also open without the secret.
                'by_itself' => ($popup->fields['trigger'] ?? null) !== 'link',
            ])->all());
    }
}
