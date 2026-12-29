<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\Fields\FieldTypes;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\TableOfContents;
use App\Content\Views\TypeViews;
use App\Core\Settings\SiteTime;
use App\Media\Library\MediaPresenter;
use App\Media\Models\Media;

/**
 * The built-in look of an entry without a template or builder tree (D-069):
 * title, date, author and the fields in their order, quiet and readable.
 */
final readonly class DefaultLook
{
    private const array SKIPPED = ['group', 'repeater', 'toggle', 'color', 'content_types'];

    public function __construct(
        private FieldTypes $fieldTypes,
        private MediaPresenter $presenter,
        private SiteTime $time,
        private TypeViews $views,
        private TableOfContents $contents,
    ) {}

    public function render(Entry $entry, ContentType $type): string
    {
        $locale = $entry->locale;
        $fields = [];
        $own = $this->views->of($type->key)?->page($entry);

        foreach ($type->fields as $field) {
            $value = $entry->fields[$field->key] ?? null;

            if ($value === null || $value === '' || $value === [] || in_array($field->type, self::SKIPPED, true) || in_array($field->key, $own['fields'] ?? [], true)) {
                continue;
            }

            $fields[] = match ($field->type) {
                'richtext' => ['kind' => 'html', 'label' => $field->label, 'value' => is_string($value) ? $this->contents->draw($value, $type, array_all($fields, fn (array $one): bool => $one['kind'] !== 'html')) : ''],
                'media' => ['kind' => 'images', 'label' => $field->label, 'value' => $this->images(ReferenceField::ids($value), $locale)],
                default => ['kind' => 'text', 'label' => $field->label, 'value' => $this->fieldTypes->of($field)->publicDisplay($value, $field)],
            };
        }

        return view('rendering.default', [
            'entry' => $entry,
            // A module's own top of the page: a product with its price.
            'top' => $own['html'] ?? null,
            'kind' => $type->key,
            'date' => $type->key !== 'page' && $entry->published_at !== null ? str_replace('-', '. ', substr($this->time->toInput($entry->published_at), 0, 10)).'.' : null,
            'author' => $type->supports('author') ? $entry->author?->name : null,
            'fields' => array_values(array_filter($fields, fn (array $field): bool => $field['value'] !== '' && $field['value'] !== [])),
        ])->render();
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{url: string, alt: string, width: int|null, height: int|null}>
     */
    private function images(array $ids, string $locale): array
    {
        $found = Media::query()->whereKey($ids)->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (string $id): ?array => ($media = $found->get($id)) instanceof Media && str_starts_with($media->mime, 'image/') ? [
            'url' => $this->presenter->url($media),
            'alt' => $media->text('alt', $locale),
            'width' => $media->width,
            'height' => $media->height,
        ] : null, $ids)));
    }
}
