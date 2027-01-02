<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Builder\Templates\DynamicData;
use App\Content\Entries\EntryList;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Views\TypeViews;
use App\Core\Settings\SiteTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The built-in look of a list without a list template (D-069): the title,
 * then every entry with its date and the start of its text, ten a page.
 */
final readonly class DefaultList
{
    public const int PER_PAGE = 10;

    private const int PER_PAGE_OF_CARDS = 12;

    public function __construct(private Locales $locales, private PublicUrls $urls, private SiteTime $time, private EntryList $list, private TypeViews $views) {}

    public function render(ListPage $page): string
    {
        $view = $this->views->ofList($page->types);
        $perPage = $view === null ? self::PER_PAGE : self::PER_PAGE_OF_CARDS;
        $entries = $this->query($page);
        $total = $page->types === [] ? 0 : (clone $entries)->count();
        $pages = min(1000, (int) ceil($total / $perPage));
        $page->listing?->order !== null ? ($page->listing->order)($entries) : $entries->orderByDesc('published_at')->orderByDesc('id');
        $found = $page->types === [] ? new Collection : $entries->skip(($page->page - 1) * $perPage)->take($perPage)->get();

        return view('rendering.list', [
            'page' => $page,
            // A module's own look of its entries (product cards), with its filter.
            'cards' => $view?->cards(array_values($found->all())),
            'filter' => $view === null || $page->listing === null ? '' : implode('', array_column($view->listValues(($page->url)(1), $page->termId, $page->listing), 'value')),
            'items' => $view !== null ? [] : $found->map(fn (Entry $entry): array => [
                'title' => $entry->title,
                'url' => (string) $this->urls->entry($entry),
                'date' => $entry->published_at === null ? null : str_replace('-', '. ', substr($this->time->toInput($entry->published_at), 0, 10)).'.',
                'excerpt' => DynamicData::excerpt($entry),
            ])->all(),
            'links' => $pages > 1 ? array_map(fn (int $number): array => ['label' => (string) $number, 'url' => $page->address($number), 'current' => $number === $page->page], range(1, $pages)) : [],
        ])->render();
    }

    /** @return Builder<Entry> */
    private function query(ListPage $page): Builder
    {
        $query = Entry::query()
            ->whereIn('type', $page->types)
            ->where('locale', $this->locales->current())
            ->where('status', EntryStatus::Published)
            ->where(fn (Builder $query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->open();

        if ($page->termId !== null) {
            $query->whereHas('terms', fn (Builder $terms) => $terms->whereKey($page->termId));
        }

        if ($page->search !== null) {
            $this->list->search($query, $page->search, $page->any);
        }

        if ($page->listing !== null) {
            ($page->listing->narrow)($query);
        }

        return $query;
    }
}
