<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Content\TableOfContents;
use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Access is checked by the "can" middleware of the routes. */
class ContentSettingsController
{
    public function show(Settings $settings, SchemaRepository $schema): Response
    {
        return Inertia::render('content/Settings', [
            'values' => [
                'revisions' => $settings->integer('content.revisions'),
                'trash_days' => $settings->integer('content.trash_days'),
                'home' => $settings->string('content.home'),
                'not_found' => $settings->string('content.not_found'),
                'toc_types' => TableOfContents::types($settings),
                'toc_at' => $settings->string('content.toc_at'),
                'toc_after' => $settings->integer('content.toc_after'),
                'toc_min' => $settings->integer('content.toc_min'),
                'toc_deep' => $settings->get('content.toc_deep') === true,
            ],
            // The types with a written text: only these can have a table of contents.
            'textTypes' => array_map(fn (ContentType $type): string => $type->plural, array_filter($schema->get()->types, fn (ContentType $type): bool => $type->public && $type->access === null && self::hasText($type))),
            // The pages a visitor can see: the home page and the "not found" page come from these.
            'pages' => Entry::query()->where('type', 'page')->where('status', EntryStatus::Published)->orderBy('title')->get(['id', 'title', 'path'])
                ->map(fn (Entry $page): array => ['id' => $page->id, 'title' => $page->title, 'path' => $page->path])->values(),
        ]);
    }

    public function update(Request $request, Settings $settings, SchemaRepository $schema, ActivityLogger $log): RedirectResponse
    {
        $page = Rule::exists('entries', 'id')->where('type', 'page')->where('status', EntryStatus::Published->value);
        $request->validate([
            'revisions' => ['required', 'integer', 'between:1,500'],
            'trash_days' => ['required', 'integer', 'between:1,3650'],
            'home' => ['nullable', 'string', $page],
            'not_found' => ['nullable', 'string', $page],
            'toc_types' => ['sometimes', 'array'],
            'toc_types.*' => ['string', Rule::in(array_keys(array_filter($schema->get()->types, self::hasText(...))))],
            'toc_at' => ['sometimes', Rule::in(TableOfContents::PLACES)],
            'toc_after' => ['sometimes', 'integer', 'between:1,20'],
            'toc_min' => ['sometimes', 'integer', 'between:1,20'],
            'toc_deep' => ['sometimes', 'boolean'],
        ]);
        $settings->set([
            'content.revisions' => $request->integer('revisions'),
            'content.trash_days' => $request->integer('trash_days'),
            'content.home' => $request->string('home')->toString(),
            'content.not_found' => $request->string('not_found')->toString(),
            ...($request->has('toc_types') ? [
                'content.toc_types' => array_values(array_unique(Value::strings($request->array('toc_types')))),
                'content.toc_at' => $request->string('toc_at', 'heading')->toString(),
                'content.toc_after' => $request->integer('toc_after', 1),
                'content.toc_min' => $request->integer('toc_min', 3),
                'content.toc_deep' => $request->boolean('toc_deep'),
            ] : []),
        ]);
        $log->log('settings.updated', meta: ['section' => 'content']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    private static function hasText(ContentType $type): bool
    {
        return array_any($type->fields, fn (FieldDefinition $field): bool => $field->type === 'richtext');
    }
}
