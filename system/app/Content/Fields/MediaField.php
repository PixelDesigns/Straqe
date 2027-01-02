<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

/** Points to files of the media library; "accept" limits their kind. */
class MediaField extends ReferenceField
{
    public const array KINDS = ['image', 'video', 'audio', 'document'];

    public function __construct(private readonly MediaLibrary $library) {}

    public function name(): string
    {
        return 'media';
    }

    public function options(): array
    {
        return ['multiple', 'accept'];
    }

    public function definitionProblems(array $definition): array
    {
        $accept = $definition['accept'] ?? [];
        $problems = self::flagProblems($definition['multiple'] ?? null, 'multiple');

        if (! is_array($accept) || array_any($accept, fn (mixed $kind): bool => ! in_array($kind, self::KINDS, true))) {
            $problems[] = ['not_allowed', 'accept', ['allowed' => implode(', ', self::KINDS)]];
        }

        return $problems;
    }

    protected function existing(array $ids, FieldDefinition $field): array
    {
        $accept = $field->options['accept'] ?? [];

        return $this->library->existing($ids, is_array($accept) ? array_values(array_filter($accept, is_string(...))) : []);
    }

    protected function titles(array $ids): array
    {
        return array_map(fn (array $summary): string => $summary['name'], $this->library->summaries($ids));
    }
}
