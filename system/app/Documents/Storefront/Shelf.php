<?php

declare(strict_types=1);

namespace App\Documents\Storefront;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Core\System\Value;
use App\Documents\CurrentFiles;
use App\Documents\DocumentAccess;
use App\Documents\DocumentExtensions;
use App\Documents\DocumentService;
use App\Documents\Models\Document;
use App\Documents\Models\Release;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Finds the documents of a list with what they serve, a few queries for all
 * of them. What it read is kept for the request.
 */
final class Shelf
{
    /** More than this a list on a page does not hold; the archive of the type goes page by page. */
    public const int MAX = 300;

    /** @var array<string, Shown> by document */
    private array $shown = [];

    public function __construct(private readonly Locales $locales, private readonly DocumentAccess $access, private readonly DocumentExtensions $more) {}

    /** @param list<Entry> $entries */
    public function prepare(array $entries): void
    {
        $ids = array_values(array_diff(array_map(DocumentService::idOf(...), $entries), array_keys($this->shown)));

        if ($ids === []) {
            return;
        }

        $documents = Document::query()->whereKey($ids)->get()->keyBy('id');
        $releases = Release::query()->whereIn('document_id', $ids)->with('files')->orderByDesc('seq')->get()->groupBy('document_id');

        foreach ($ids as $id) {
            $document = $documents->get($id) ?? new Document()->forceFill(['id' => $id]);
            $all = array_values($releases->get($id)?->all() ?? []);
            $this->shown[$id] = new Shown($document, CurrentFiles::of($all, $document->current_release_id), $all);
        }
    }

    public function of(Entry $entry): Shown
    {
        $this->prepare([$entry]);

        return $this->shown[DocumentService::idOf($entry)];
    }

    public function forget(): void
    {
        $this->shown = [];
    }

    /**
     * The documents of a scope ("all", "category-{term}", "type-{term}")
     * with something to download, by title. Without a request only those for
     * everybody; with one those too that this visitor may open.
     *
     * @return list<Entry>
     */
    public function listed(string $scope, ?Request $request = null): array
    {
        $entries = $this->query($scope)->when($request === null, fn (Builder $query) => $query->open())->limit(self::MAX)->get()->all();
        $entries = array_values($entries);
        $this->prepare($entries);

        return array_values(array_filter($entries, fn (Entry $entry): bool => $this->of($entry)->current->files !== []
            && ($request === null || $this->access->admits($this->of($entry)->document, $request))));
    }

    /**
     * Closed ones whose title anybody may know.
     *
     * @return list<Entry>
     */
    public function teasers(string $scope): array
    {
        $ids = $this->closed($scope)->where('documents.teaser', true)->limit(self::MAX)->pluck('entries.id')->all();
        $entries = $ids === [] ? [] : array_values($this->query($scope)->whereKey($ids)->get()->all());
        $this->prepare($entries);

        return $entries;
    }

    /** Whether somebody signed in could see more than everybody. */
    public function hasClosed(string $scope): bool
    {
        return $this->closed($scope)->where('documents.access', '!=', DocumentAccess::LINK)->exists();
    }

    /** @return array<string, string> what a list of another module says of its documents */
    public function notes(string $scope): array
    {
        return preg_match('/^([a-z]+)-([0-9a-z]{26})$/', $scope, $match) === 1 ? array_filter($this->more->scope($match[1], $match[2]) ?? []) : [];
    }

    /**
     * Those of some documents that this visitor may open.
     *
     * @param  list<string>  $ids
     * @return list<Entry>
     */
    public function byDocuments(array $ids, Request $request): array
    {
        $entries = array_values($this->query('all')->whereIn('entries.translation_group', $ids)->limit(self::MAX)->get()->all());
        $this->prepare($entries);

        return array_values(array_filter($entries, fn (Entry $entry): bool => $this->of($entry)->current->files !== [] && $this->access->admits($this->of($entry)->document, $request)));
    }

    /** @return Builder<Entry> */
    private function closed(string $scope): Builder
    {
        return $this->query($scope)->reorder()->join('documents', 'documents.id', '=', 'entries.translation_group')->where('documents.access', '!=', DocumentAccess::ALL)->whereNotNull('documents.current_release_id');
    }

    /** @return Builder<Entry> */
    private function query(string $scope): Builder
    {
        [$kind, $id] = preg_match('/^([a-z]+)-([0-9a-z]{26})$/', $scope, $match) === 1 ? [$match[1], $match[2]] : [$scope, ''];
        $query = Entry::query()->with('terms')->where('entries.type', DocumentService::TYPE)->where('entries.locale', $this->locales->current())->where('entries.status', EntryStatus::Published)
            ->where(fn (Builder $query) => $query->whereNull('entries.published_at')->orWhere('entries.published_at', '<=', now()))->whereNull('entries.password')
            ->orderBy('entries.title')->orderBy('entries.id');

        if ($id !== '' && in_array($kind, ['category', 'type'], true)) {
            $query->whereHas('terms', fn (Builder $terms) => $terms->whereIn('terms.id', self::branch($id)));
        } elseif ($id !== '' && ($documents = $this->more->scope($kind, $id)) !== null) {
            $query->whereIn('entries.translation_group', array_keys($documents));
        } elseif ($scope !== 'all') {
            // A name that means nothing shows nothing, never everything.
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /** @return list<string> the term and everything under it */
    private static function branch(string $id): array
    {
        $ids = [$id];

        for ($level = [$id], $depth = 0; $level !== [] && $depth < 10; $depth++) {
            $level = array_values(array_diff(Value::strings(Term::query()->whereIn('parent_id', $level)->pluck('id')->all()), $ids));
            $ids = [...$ids, ...$level];
        }

        return $ids;
    }
}
