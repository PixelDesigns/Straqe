<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Models\Term;
use App\Content\Schema\FieldDefinition;
use App\Core\System\Value;

class TermsField extends ReferenceField
{
    public function name(): string
    {
        return 'terms';
    }

    public function options(): array
    {
        return ['taxonomy', 'multiple'];
    }

    public function definitionProblems(array $definition): array
    {
        $problems = self::flagProblems($definition['multiple'] ?? null, 'multiple');

        if (! is_string($definition['taxonomy'] ?? null)) {
            $problems[] = ['no_taxonomy', 'taxonomy', []];
        }

        return $problems;
    }

    protected function existing(array $ids, FieldDefinition $field): array
    {
        return Value::strings(Term::query()->whereKey($ids)->where('taxonomy', $field->options['taxonomy'])->pluck('id')->all());
    }

    protected function titles(array $ids): array
    {
        return Value::texts(Term::query()->whereKey($ids)->pluck('name', 'id')->all());
    }
}
