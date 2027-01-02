<?php

declare(strict_types=1);

namespace App\Documents;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;
use App\Documents\Files\FileLanguages;
use App\Documents\Models\Acknowledgement;
use App\Documents\Models\DocumentFile;
use App\Documents\Models\Link;
use App\Documents\Models\Release;
use App\Documents\Storefront\DocumentPages;
use App\Media\Uploads\ChunkedUpload;

/** What the editor of a document shows of its files and rules. */
final readonly class DocumentPanel
{
    public function __construct(private DocumentService $documents, private DocumentAccess $access, private Locales $locales, private PublicUrls $urls, private Stats $stats, private Links $links, private Readers $readers) {}

    /** @return array<string, mixed> */
    public function data(Entry $entry): array
    {
        $document = $this->documents->of($entry);
        $releases = $document->releases()->with('files')->get();
        $current = CurrentFiles::of($releases, $document->current_release_id);
        $served = array_map(fn (array $one): string => $one['file']->id, $current->files);
        $address = fn (string $rest): string => SiteUrl::to($this->urls->to('/'.DocumentPages::PATH.'/'.$rest, $entry->locale));

        return [
            'id' => $entry->id,
            'link' => $address($document->id),
            'releases' => array_values($releases->map(fn (Release $release): array => [
                'id' => $release->id,
                'version' => $release->version(),
                'label' => $release->label,
                'note' => $release->note ?? '',
                'created_at' => $release->created_at->toIso8601String(),
                'current' => $release->id === $document->current_release_id,
                'files' => array_values($release->files->map(fn (DocumentFile $file): array => [
                    'id' => $file->id, 'language' => $file->language, 'language_name' => FileLanguages::name($file->language), 'name' => $file->name, 'size' => $file->size,
                    'served' => in_array($file->id, $served, true), 'url' => $address(DocumentPages::FILE.'/'.$file->id),
                ])->all()),
            ])->all()),
            'settings' => [
                'access' => $document->access,
                'emails' => implode("\n", DocumentAccess::emails($document)),
                'teaser' => $document->teaser,
                'acknowledge' => $document->acknowledge,
                'history' => $document->history,
                'valid_until' => $document->valid_until?->format('Y-m-d'),
            ],
            'kinds' => $this->access->kinds(),
            'languages' => FileLanguages::options([$entry->locale, ...$this->locales->all()]),
            'upload' => ['allowed' => $this->documents->extensions(), 'max_bytes' => $this->documents->maxBytes(), 'chunk_bytes' => ChunkedUpload::CHUNK_BYTES],
            'links' => array_values(Link::query()->where('document_id', $document->id)->latest()->orderByDesc('id')->limit(50)->get()->map(fn (Link $link): array => [
                'id' => $link->id, 'note' => $link->note, 'email' => $link->email, 'expires_at' => $link->expires_at->toIso8601String(), 'uses' => $link->uses, 'open' => $link->isOpen(), 'url' => $link->isOpen() ? $this->links->of($link) : null,
            ])->all()),
            'readers' => array_values($this->readers->list($document->id, 50)->map(fn (Acknowledgement $one): array => [
                'id' => $one->id, 'name' => $one->name, 'email' => $one->email, 'version' => $one->release->version(), 'at' => $one->created_at->toIso8601String(),
            ])->all()),
            'missing' => $this->readers->missing($document),
            'stats' => ['total' => $document->downloads, ...$this->stats->recent($document->id)],
        ];
    }

    /**
     * Beside the title in the list of the documents.
     *
     * @param  list<Entry>  $entries
     * @return array<string, array<string, string>>
     */
    public function columns(array $entries): array
    {
        $documents = Models\Document::query()->whereKey(array_map(DocumentService::idOf(...), $entries))->get()->keyBy('id');
        $releases = Release::query()->whereKey($documents->pluck('current_release_id')->filter()->all())->get()->keyBy('id');
        $columns = [];

        foreach ($entries as $entry) {
            $document = $documents->get(DocumentService::idOf($entry));
            $release = $document === null ? null : $releases->get((string) $document->current_release_id);
            $until = $document?->valid_until;
            $columns[$entry->id] = [
                'document_version' => $release === null ? (string) __('documents.no_file') : $release->version(),
                'document_access' => (string) __('documents.access.'.($document->access ?? DocumentAccess::ALL)),
                'document_until' => $until === null ? '' : $until->format('Y-m-d').($until->endOfDay()->isPast() ? ' – '.__('documents.expired') : ''),
                'document_downloads' => (string) ($document->downloads ?? 0),
            ];
        }

        return $columns;
    }
}
