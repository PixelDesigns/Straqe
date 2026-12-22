<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Fields\MediaLibrary;
use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → SEO: what every page tells search engines and shares by default. */
final readonly class SeoSettingsController
{
    public function show(Settings $settings, MediaLibrary $media): Response
    {
        $values = [
            'description' => $settings->string('seo.description'),
            'image' => $settings->string('seo.image'),
            'logo' => $settings->string('seo.logo'),
            'icon' => $settings->string('seo.icon'),
            'hidden' => $settings->get('seo.hidden') === true,
            'ai_training' => $settings->get('seo.ai_training') !== false,
            'llms_txt' => $settings->get('seo.llms_txt') === true,
        ];

        return Inertia::render('site/Seo', [
            'values' => $values,
            'media' => (object) $media->summaries(array_values(array_filter([$values['image'], $values['logo'], $values['icon']]))),
        ]);
    }

    public function update(Request $request, Settings $settings, MediaLibrary $media, ActivityLogger $log): RedirectResponse
    {
        $request->validate([
            'description' => ['nullable', 'string', 'max:320'],
            'image' => ['nullable', 'ulid'],
            'logo' => ['nullable', 'ulid'],
            'icon' => ['nullable', 'ulid'],
            'hidden' => ['boolean'],
            'ai_training' => ['boolean'],
            'llms_txt' => ['boolean'],
        ]);
        $images = $media->existing(array_values(array_filter([$request->string('image')->toString(), $request->string('logo')->toString(), $request->string('icon')->toString()])), ['image']);
        $settings->set([
            'seo.description' => $request->string('description')->squish()->toString(),
            'seo.image' => in_array($request->string('image')->toString(), $images, true) ? $request->string('image')->toString() : '',
            'seo.logo' => in_array($request->string('logo')->toString(), $images, true) ? $request->string('logo')->toString() : '',
            'seo.icon' => in_array($request->string('icon')->toString(), $images, true) ? $request->string('icon')->toString() : '',
            'seo.hidden' => $request->boolean('hidden'),
            'seo.ai_training' => $request->boolean('ai_training'),
            'seo.llms_txt' => $request->boolean('llms_txt'),
        ]);
        $log->log('settings.updated', meta: ['section' => 'seo']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
