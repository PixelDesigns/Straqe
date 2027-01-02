<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Jobs\ReindexContent;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaFolders;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\Taxonomy;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** What the definition files contain, and what is wrong with them. */
class SchemaController
{
    public function show(SchemaRepository $repository, SchemaFolders $folders): Response
    {
        // Made in the admin, or a type of the files with fields added there.
        $own = function (string $folder, string $key) use ($repository): ?string {
            $definition = $repository->ownDefinition($folder, $key);

            return $definition === null ? null : (isset($definition['label']) ? 'all' : 'fields');
        };
        $schema = $repository->get();
        $counts = Entry::query()->toBase()->groupBy('type')->selectRaw('type, count(*) as total')->pluck('total', 'type');
        $names = fn (FieldDefinition ...$fields): array => array_map(
            fn (FieldDefinition $field): array => ['key' => $field->key, 'type' => $field->type, 'label' => $field->label, 'client' => $field->clientEditable],
            array_values($fields),
        );

        return Inertia::render('content/Schema', [
            'editable' => $folders->own() !== null,
            'problems' => $schema->problems,
            'types' => array_values(array_map(fn (ContentType $type): array => [
                'key' => $type->key,
                'label' => $type->plural,
                'prefix' => $type->public ? $type->urlPrefix.'/' : null,
                'count' => Value::int($counts[$type->key] ?? 0),
                'icon' => $type->icon,
                'own' => $own('content-types', $type->key),
                // Those with a right of their own are the builder's (headers, templates).
                'editable' => $type->access === null,
                'fields' => $names(...$type->fields),
            ], $schema->types)),
            'taxonomies' => array_values(array_map(fn (Taxonomy $taxonomy): array => [
                'key' => $taxonomy->key,
                'label' => $taxonomy->plural,
                'own' => $own('taxonomies', $taxonomy->key),
                'editable' => true,
                'fields' => $names(...$taxonomy->fields),
            ], $schema->taxonomies)),
            // Their file is missing or broken; the content is still there.
            'orphans' => $counts->except(array_keys($schema->types))->map(fn (mixed $count, string $key): array => ['key' => $key, 'count' => Value::int($count)])->values(),
        ]);
    }

    public function reindex(): RedirectResponse
    {
        ReindexContent::dispatch();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('content.reindex_started')]);

        return back();
    }
}
