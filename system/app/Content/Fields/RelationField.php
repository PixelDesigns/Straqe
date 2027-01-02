<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\FieldDefinition;
use App\Core\System\Value;

class RelationField extends ReferenceField
{
    public function name(): string
    {
        return 'relation';
    }

    public function options(): array
    {
        return ['to', 'also', 'multiple'];
    }

    public function definitionProblems(array $definition): array
    {
        $to = $definition['to'] ?? null;
        $problems = self::flagProblems($definition['multiple'] ?? null, 'multiple');

        if (! is_array($to) || $to === [] || array_filter($to, is_string(...)) !== $to) {
            $problems[] = ['no_relation_target', 'to', []];
        }

        // Types of other modules: they count only while that module is on.
        $also = $definition['also'] ?? [];

        if (! is_array($also) || array_filter($also, is_string(...)) !== $also) {
            $problems[] = ['no_relation_also', 'also', []];
        }

        return $problems;
    }

    protected function existing(array $ids, FieldDefinition $field): array
    {
        return Value::strings(Entry::query()->whereKey($ids)->whereIn('type', $field->strings('to'))->pluck('id')->all());
    }

    protected function titles(array $ids): array
    {
        return Value::texts(Entry::query()->whereKey($ids)->pluck('title', 'id')->all());
    }

    protected function publicTitles(array $ids): array
    {
        return Value::texts(Entry::query()->whereKey($ids)->where('status', EntryStatus::Published)->open()->pluck('title', 'id')->all());
    }
}
