<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** The filtered list of the library and of the picker. */
final readonly class MediaQuery
{
    public const int PER_PAGE = 60;

    public function __construct(private MediaPresenter $presenter) {}

    /**
     * @param  string|null  $folder  null for every folder, "root" for those outside folders
     * @param  list<string>  $kinds
     * @param  bool  $unused  only the files used nowhere
     * @return array{items: list<array<string, mixed>>, page: int, last_page: int, total: int}
     */
    public function page(?string $folder, array $kinds, string $search, int $page, bool $unused = false): array
    {
        /** @var LengthAwarePaginator<int, Media> $result */
        $result = Media::query()
            ->when($folder === 'root', fn (Builder $query) => $query->whereNull('folder_id'))
            ->when($folder !== null && $folder !== 'root', fn (Builder $query) => $query->where('folder_id', $folder))
            ->when($kinds !== [], fn (Builder $query) => $query->whereIn('kind', array_map(fn (string $kind): string => MediaKind::from($kind)->value, $kinds)))
            ->when($search !== '', function (Builder $query) use ($search): void {
                foreach (preg_split('/\s+/u', $search) ?: [] as $word) {
                    $query->where('search_text', 'like', '%'.addcslashes($word, '%_\\').'%');
                }
            })
            // "Not used anywhere" (M11.4): no entry, field or builder element points at it.
            ->when($unused, fn (Builder $query) => $query->whereNotExists(fn (QueryBuilder $usages) => $usages->from('media_usages')->whereColumn('media_usages.media_id', 'media.id')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, page: max(1, $page));

        return [
            'items' => array_values(array_map(fn (Media $media): array => [...$this->presenter->summary($media), 'size' => $media->size, 'created_at' => $media->created_at->toIso8601String()], $result->items())),
            'page' => $result->currentPage(),
            'last_page' => $result->lastPage(),
            'total' => $result->total(),
        ];
    }
}
