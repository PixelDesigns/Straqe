<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Access is checked by the "can" middleware of the routes. */
class ContentSettingsController
{
    public function show(Settings $settings): Response
    {
        return Inertia::render('content/Settings', [
            'values' => [
                'revisions' => $settings->integer('content.revisions'),
                'trash_days' => $settings->integer('content.trash_days'),
                'home' => $settings->string('content.home'),
                'not_found' => $settings->string('content.not_found'),
            ],
            // The pages a visitor can see: the home page and the "not found" page come from these.
            'pages' => Entry::query()->where('type', 'page')->where('status', EntryStatus::Published)->orderBy('title')->get(['id', 'title', 'path'])
                ->map(fn (Entry $page): array => ['id' => $page->id, 'title' => $page->title, 'path' => $page->path])->values(),
        ]);
    }

    public function update(Request $request, Settings $settings, ActivityLogger $log): RedirectResponse
    {
        $page = Rule::exists('entries', 'id')->where('type', 'page')->where('status', EntryStatus::Published->value);
        $request->validate([
            'revisions' => ['required', 'integer', 'between:1,500'],
            'trash_days' => ['required', 'integer', 'between:1,3650'],
            'home' => ['nullable', 'string', $page],
            'not_found' => ['nullable', 'string', $page],
        ]);
        $settings->set([
            'content.revisions' => $request->integer('revisions'),
            'content.trash_days' => $request->integer('trash_days'),
            'content.home' => $request->string('home')->toString(),
            'content.not_found' => $request->string('not_found')->toString(),
        ]);
        $log->log('settings.updated', meta: ['section' => 'content']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
