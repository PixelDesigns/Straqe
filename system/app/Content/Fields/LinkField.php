<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;
use App\Core\System\Value;

/**
 * { "url": …, "label": …, "target": "_self" | "_blank" }. A link to an entry
 * is stored as "entry:<id>", so it survives when the URL of that entry changes.
 */
class LinkField extends FieldType
{
    private const string URL = '~^(https?://[^\s]+|mailto:[^\s]+|tel:[+0-9 ()/-]+|/(?!/)[^\s]*|#[^\s]*|entry:[0-9a-hjkmnp-tv-z]{26})$~i';

    public function name(): string
    {
        return 'link';
    }

    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        return [
            $path => ['nullable', 'array'],
            "{$path}.url" => [$field->required && $strict ? 'required' : 'nullable', 'string', 'max:2000', 'regex:'.self::URL],
            "{$path}.label" => ['nullable', 'string', 'max:255'],
            "{$path}.target" => ['nullable', 'in:_self,_blank'],
        ];
    }

    /** @return array{url: string, label: string|null, target: string}|null */
    public function normalize(mixed $value, FieldDefinition $field): ?array
    {
        $url = is_array($value) ? self::text($value['url'] ?? null) : null;

        return $url === null ? null : [
            'url' => $url,
            'label' => self::text($value['label'] ?? null),
            'target' => ($value['target'] ?? null) === '_blank' ? '_blank' : '_self',
        ];
    }

    public function toForm(mixed $value, FieldDefinition $field): mixed
    {
        return is_array($value) ? $value : ['url' => null, 'label' => null, 'target' => '_self'];
    }

    public function searchText(mixed $value, FieldDefinition $field): string
    {
        return is_array($value) && is_string($value['label'] ?? null) ? $value['label'] : '';
    }

    public function display(mixed $value, FieldDefinition $field): string
    {
        return is_array($value) ? trim(Value::string($value['label'] ?? '').' '.Value::string($value['url'] ?? '')) : '';
    }
}
