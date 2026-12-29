<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Media\Library\FolderService;

/** What the settings of the elements offer to choose from: in the builder, and in the text editor (D-175). */
final readonly class PanelData
{
    /** @return list<array{key: string, label: string, fields: list<array{key: string, label: string, type: string}>}> the types a list element can list, with the fields a list can filter and order by */
    public function queryTypes(): array
    {
        return array_map(fn (ContentType $type): array => [
            'key' => $type->key,
            'label' => $type->plural,
            'fields' => array_map(
                fn (string $key, FieldDefinition $field): array => ['key' => $key, 'label' => (string) $field->label, 'type' => $field->type],
                array_keys($type->indexedFields()),
                array_values($type->indexedFields()),
            ),
        ], app(PublicTypes::class)->all());
    }

    /** @return array<string, list<array{key: string, label: string, kind: string}>> what an entry of each type can show, for the bindings inside a list */
    public function typeSources(): array
    {
        $data = app(DynamicData::class);
        $sources = [];

        foreach (app(SchemaRepository::class)->get()->types as $type) {
            if ($type->public && $type->access === null) {
                $sources[$type->key] = $data->sources($type, whole: false);
            }
        }

        return $sources;
    }

    /** @return list<array{id: string, name: string, depth: int, count: int}> the folders a gallery can show, never a protected one */
    public function mediaFolders(): array
    {
        return array_values(array_map(fn (array $folder): array => ['id' => $folder['id'], 'name' => $folder['name'], 'depth' => $folder['depth'], 'count' => $folder['count']], array_filter(app(FolderService::class)->tree(), fn (array $folder): bool => ! $folder['locked'])));
    }
}
