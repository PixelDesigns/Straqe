<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Content\Models\EntryStatus;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Media\Images\MediaConfig;
use App\Media\Models\Media;
use App\Media\Models\MediaStatus;
use App\Media\Models\MediaVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/** What the admin shows about a file. */
final readonly class MediaPresenter
{
    public function __construct(
        private MediaStorage $storage,
        private Settings $settings,
    ) {}

    /**
     * Enough for grids, pickers and fields.
     *
     * @return array{id: string, name: string, kind: string, extension: string, url: string, thumb: string|null, width: int|null, height: int|null, alt: string, status: string}
     */
    public function summary(Media $media): array
    {
        return [
            'id' => $media->id,
            'name' => $media->filename,
            'kind' => $media->kind->value,
            'extension' => $media->extension,
            'url' => $this->url($media),
            'thumb' => $this->thumb($media),
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $media->text('alt', $this->settings->string('site.locale')),
            'status' => $media->status->value,
            'protected' => $media->protected,
        ];
    }

    /** @return array<string, mixed> everything the details panel needs */
    public function details(Media $media): array
    {
        $locale = $this->settings->string('site.locale');

        return [
            ...$this->summary($media),
            'original_name' => $media->original_name,
            'mime' => $media->mime,
            'size' => $media->size,
            'folder_id' => $media->folder_id,
            'alt' => $media->alt[$locale] ?? '',
            'title' => $media->title[$locale] ?? '',
            'caption' => $media->caption[$locale] ?? '',
            'focal' => $media->focal_x === null || $media->focal_y === null ? null : [$media->focal_x, $media->focal_y],
            'note' => $media->variants['note'] ?? null,
            'variants' => array_map(fn (array $size): array => [
                'width' => $size['width'],
                'height' => $size['height'],
                'files' => array_map(fn (string $file): string => $this->storage->url($file), $size['files']),
            ], $media->variants['sizes'] ?? []),
            'uploaded_by' => $media->uploader?->name,
            'created_at' => $media->created_at->toIso8601String(),
            'usages' => $this->usages($media),
            // The files it had before (D-182), the latest first.
            'versions' => MediaVersion::query()->where('media_id', $media->id)->with('replacer:id,name')->orderByDesc('id')->get()
                ->map(fn (MediaVersion $version): array => [
                    ...$version->only(['id', 'extension', 'size', 'width', 'height']),
                    'name' => $version->original_name,
                    'replaced_by' => $version->replacer?->name,
                    'replaced_at' => $version->created_at->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * The entries that use the file, with the fields it is in.
     *
     * @return list<array{id: string, title: string, type: string, type_label: string, status: string, fields: list<string>, url: string}>
     */
    public function usages(Media $media): array
    {
        $rows = DB::table('media_usages')
            ->join('entries', 'entries.id', '=', 'media_usages.entry_id')
            ->where('media_usages.media_id', $media->id)
            ->orderBy('entries.title')
            ->get(['entries.id', 'entries.title', 'entries.type', 'entries.status', 'media_usages.field_key']);
        // Not injected: the schema needs the field types, and the media field needs this.
        $schema = app(SchemaRepository::class)->get();
        $usages = [];

        foreach ($rows as $row) {
            $type = $schema->type(Value::string($row->type));
            $usages[Value::string($row->id)] ??= [
                'id' => Value::string($row->id),
                'title' => Value::string($row->title),
                'type' => Value::string($row->type),
                'type_label' => $type->singular ?? Value::string($row->type),
                'status' => EntryStatus::from(Value::string($row->status))->value,
                'fields' => [],
                'url' => route('content.edit', [Value::string($row->type), Value::string($row->id)], false),
            ];
            $usages[Value::string($row->id)]['fields'][] = match (true) {
                // The elements of the builder, the variants of a product.
                Lang::has('media.usage_'.Value::string($row->field_key)) => __('media.usage_'.Value::string($row->field_key)),
                $type === null => Value::string($row->field_key),
                default => self::label($type->fields, explode('.', Value::string($row->field_key))),
            };
        }

        return array_values($usages);
    }

    /** Where the browser can show it. Waiting images only exist in private. */
    public function url(Media $media): string
    {
        return $media->status === MediaStatus::Pending && $media->variants === []
            ? route('media.file', $media, false)
            : $this->storage->url($media->path);
    }

    /** The proportional sizes in the original format, and the image itself as the largest. */
    public function srcset(Media $media): string
    {
        $candidates = $this->widths($media);

        return implode(', ', array_map(fn (int $width, string $url): string => "{$url} {$width}w", array_keys($candidates), $candidates));
    }

    /** @return array<int, string> addresses by width, the image itself as the largest; empty when it has no sizes */
    public function widths(Media $media): array
    {
        if (! $media->isImage() || $media->width === null) {
            return [];
        }

        $candidates = [];

        foreach ($media->variants['sizes'] ?? [] as $size) {
            $file = $size['files'][$media->extension] ?? null;

            // A cropped size has other proportions, it does not belong here.
            if ($file !== null && $media->height !== null && abs($size['width'] / max(1, $size['height']) - $media->width / $media->height) < 0.02) {
                $candidates[$size['width']] = $this->storage->url($file);
            }
        }

        if ($candidates === []) {
            return [];
        }

        $candidates[$media->width] = $this->storage->url($media->path);
        ksort($candidates);

        return $candidates;
    }

    private function thumb(Media $media): ?string
    {
        if (! $media->isImage()) {
            return null;
        }

        $files = $media->variants['sizes'][MediaConfig::THUMBNAIL]['files'] ?? [];

        if (! isset($files[$media->extension])) {
            return $this->url($media);
        }

        // A moved focal point cuts it again under the same name.
        return $this->storage->url($files[$media->extension]).($media->focal_x === null ? '' : '?v='.substr(sha1("{$media->focal_x}-{$media->focal_y}"), 0, 8));
    }

    /**
     * "Galéria / Kép" for "gallery.image".
     *
     * @param  list<FieldDefinition>  $fields
     * @param  list<string>  $keys
     */
    private static function label(array $fields, array $keys): string
    {
        $labels = [];

        foreach ($keys as $key) {
            $field = array_values(array_filter($fields, fn (FieldDefinition $field): bool => $field->key === $key))[0] ?? null;

            if ($field === null) {
                return implode('.', $keys);
            }

            $labels[] = $field->label;
            $fields = $field->fields;
        }

        return implode(' / ', $labels);
    }
}
