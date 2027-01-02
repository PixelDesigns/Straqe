<?php

declare(strict_types=1);

namespace App\Documents\Storefront;

use App\Content\Models\Entry;
use App\Content\Views\Listing;
use App\Content\Views\TypeView;
use App\Core\Http\SiteUrl;
use App\Documents\Files\DocumentStorage;
use App\Documents\Files\FileLanguages;
use App\Documents\Models\DocumentFile;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** The documents on the public pages: for the templates, the built-in look, the search engines and the API. */
final readonly class DocumentView implements TypeView
{
    private const array TEXTS = ['version', 'released', 'file', 'valid_until'];

    public function __construct(private Shelf $shelf, private DocumentMarkup $markup) {}

    public function prepare(array $entries): void
    {
        $this->shelf->prepare($entries);
    }

    public function sources(bool $whole): array
    {
        return [
            ...array_map(fn (string $key): array => ['key' => "document.{$key}", 'label' => (string) __("documents.sources.{$key}"), 'kind' => 'text'], self::TEXTS),
            ...array_map(fn (string $key): array => ['key' => "document.{$key}", 'label' => (string) __("documents.sources.{$key}"), 'kind' => 'module'], ['box', ...($whole ? ['history'] : [])]),
        ];
    }

    public function values(Entry $entry, bool $whole): array
    {
        $shown = $this->shelf->of($entry);
        $release = $shown->current->release;
        $file = $shown->current->best($entry->locale);
        $text = fn (string $value): array => ['kind' => 'text', 'value' => $value];

        return [
            'document.version' => $text($release?->version() ?? ''),
            'document.released' => $text($release === null ? '' : $this->markup->day($release->created_at)),
            'document.file' => $text($file === null ? '' : DocumentMarkup::kind($file)),
            'document.valid_until' => $text($shown->document->valid_until === null ? '' : DocumentMarkup::date($shown->document->valid_until)),
            'document.box' => ['kind' => 'module', 'value' => $this->markup->box($entry)],
            'document.history' => ['kind' => 'module', 'value' => $whole ? $this->markup->history($entry) : ''],
        ];
    }

    public function listSources(): array
    {
        return [];
    }

    public function listValues(string $address, ?string $termId, Listing $listing): array
    {
        return [];
    }

    public function listing(array $query): Listing
    {
        return new Listing([], fn (Builder $entries) => null, function (Builder $entries): void {
            $entries->orderBy('title')->orderBy('entries.id');
        });
    }

    public function page(Entry $entry): array
    {
        return ['html' => $this->markup->page($entry), 'fields' => ['code', 'publisher', 'summary', 'cover']];
    }

    public function cards(array $entries): string
    {
        return '<style>'.DocumentMarkup::css().'</style><div class="b-documents" data-cms-documents data-layout="list">'.$this->markup->items($entries).'</div>';
    }

    public function schema(Entry $entry, string $url, Closure $absolute): ?array
    {
        $shown = $this->shelf->of($entry);
        $release = $shown->current->release;

        if ($release === null) {
            return null;
        }

        $text = fn (string $key): string => is_string($entry->fields[$key] ?? null) ? $entry->fields[$key] : '';
        $code = $text('code');
        $summary = $text('summary');
        $publisher = $text('publisher');

        return [
            '@type' => 'DigitalDocument', '@id' => $url.'#document', 'name' => $entry->title, 'url' => $url,
            ...($summary === '' ? [] : ['description' => $summary]),
            ...($code === '' ? [] : ['identifier' => $code]),
            ...($publisher === '' ? [] : ['publisher' => ['@type' => 'Organization', 'name' => $publisher]]),
            'version' => $release->version(),
            'dateModified' => $release->created_at->toIso8601String(),
            ...($shown->document->valid_until === null ? [] : ['expires' => $shown->document->valid_until->format('Y-m-d')]),
            'inLanguage' => array_values(array_diff(array_keys($shown->current->files), [FileLanguages::MANY])),
            'encoding' => array_values(array_map(fn (array $one): array => $this->media($one['file'], $absolute), $shown->current->files)),
        ];
    }

    public function api(Entry $entry): array
    {
        $shown = $this->shelf->of($entry);

        return ['document' => [
            'version' => $shown->current->release?->version(),
            'released_at' => $shown->current->release?->created_at->toIso8601ZuluString(),
            'valid_until' => $shown->document->valid_until?->format('Y-m-d'),
            'files' => array_values(array_map(fn (array $one): array => [
                'language' => $one['file']->language, 'version' => $one['release']->version(), 'type' => DocumentStorage::mime($one['file']), 'size' => $one['file']->size,
                'url' => SiteUrl::to($this->markup->address($shown->document->id.'/'.$one['file']->language)),
            ], $shown->current->files)),
        ]];
    }

    /** @return array<string, mixed> */
    private function media(DocumentFile $file, Closure $absolute): array
    {
        return ['@type' => 'MediaObject', 'contentUrl' => $absolute($this->markup->address($file->document_id.'/'.$file->language)), 'encodingFormat' => DocumentStorage::mime($file), 'contentSize' => (string) $file->size,
            ...($file->language === FileLanguages::MANY ? [] : ['inLanguage' => $file->language])];
    }
}
