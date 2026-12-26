<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;

/**
 * A choice among the public content types of the site, e.g. where a header
 * shows. Stores their keys; types that are gone or switched off drop out.
 */
class ContentTypesField extends SelectField
{
    public function name(): string
    {
        return 'content_types';
    }

    public function options(): array
    {
        return ['multiple', 'taxonomies'];
    }

    public function definitionProblems(array $definition): array
    {
        return [
            ...self::flagProblems($definition['multiple'] ?? null, 'multiple'),
            ...self::flagProblems($definition['taxonomies'] ?? null, 'taxonomies'),
        ];
    }

    public function clientOptions(FieldDefinition $field): array
    {
        return ['options' => (object) $this->choices($field)];
    }

    /** @return array<string, string> */
    protected function choices(FieldDefinition $field): array
    {
        // Asked here, not injected: the schema itself is built from the field types.
        $schema = app(SchemaRepository::class)->get();
        $types = array_filter($schema->types, fn (ContentType $type): bool => $type->public && $type->access === null);
        $choices = array_map(fn (ContentType $type): string => $type->plural, $types);

        // "taxonomy:category": the pages of a taxonomy's terms (e.g. a list template).
        if (($field->options['taxonomies'] ?? false) === true) {
            foreach ($schema->taxonomies as $taxonomy) {
                if ($taxonomy->public) {
                    $choices["taxonomy:{$taxonomy->key}"] = $taxonomy->plural;
                }
            }
        }

        return $choices;
    }
}
