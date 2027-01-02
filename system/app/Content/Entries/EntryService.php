<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\ContentException;
use App\Content\Events\EntryDuplicated;
use App\Content\Events\EntryExpired;
use App\Content\Fields\FieldSet;
use App\Content\Models\Entry;
use App\Content\Models\EntryRevision;
use App\Content\Models\EntryStatus;
use App\Content\Models\RevisionKind;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final readonly class EntryService
{
    public function __construct(
        private SchemaRepository $schema,
        private FieldSet $fieldSet,
        private EntryPaths $paths,
        private EntryIndexer $indexer,
        private Revisions $revisions,
        private ActivityLogger $log,
        private Settings $settings,
        private PublicUrls $urls,
    ) {}

    public function create(ContentType $type, string $title, User $author, ?Entry $parent = null, ?string $locale = null): Entry
    {
        return DB::transaction(function () use ($type, $title, $author, $parent, $locale): Entry {
            $entry = new Entry;
            $entry->type = $type->key;
            $entry->locale = $locale ?? $this->settings->string('site.locale');
            $entry->translation_group = strtolower((string) Str::ulid());
            $entry->title = $title;
            $entry->slug = '';
            $entry->status = EntryStatus::Draft;
            $entry->author_id = $author->id;
            $entry->updated_by = $author->id;
            $entry->parent_id = $type->hierarchical ? $parent?->id : null;
            $entry->sort_order = $this->lastPosition($entry) + 1;
            $entry->fields = $this->fieldSet->defaults($type->fields);
            $this->paths->assign($entry);
            $this->indexer->fillSearchText($entry, $type);
            $entry->save();
            $this->indexer->sync($entry, $type, []);

            return $entry;
        });
    }

    /**
     * "New": an empty entry, opened in the editor at once. Until its first
     * save it is in no list (Entry::SAVED); what the user left unsaved
     * before goes now, the rest at night.
     */
    public function start(ContentType $type, User $author, ?string $locale = null): Entry
    {
        $locale ??= $this->settings->string('site.locale');

        return DB::transaction(function () use ($type, $author, $locale): Entry {
            // Not the one open in another tab: that is locked.
            self::unsaved()->where('author_id', $author->id)->where('type', $type->key)->whereNull('locked_by')->get()->each->delete();

            $entry = new Entry;
            $entry->is_new = true;
            $entry->type = $type->key;
            $entry->locale = $locale;
            $entry->translation_group = strtolower((string) Str::ulid());
            $entry->title = '';
            $entry->slug = '';
            $entry->status = EntryStatus::Draft;
            $entry->author_id = $author->id;
            $entry->updated_by = $author->id;
            $entry->fields = $this->fieldSet->defaults($type->fields);
            $entry->save();

            return $entry;
        });
    }

    /** The first autosave: from now on it is a draft like any other, so nothing typed is lost. */
    public function keep(Entry $entry, string $title): void
    {
        if (! $entry->is_new) {
            return;
        }

        DB::transaction(function () use ($entry, $title): void {
            $entry->title = $title;
            $this->settle($entry);
            $this->paths->assign($entry);
            $this->indexer->fillSearchText($entry, $this->type($entry));
            $entry->save();
        });
    }

    public function deleteUnsaved(): int
    {
        $old = self::unsaved()->where('updated_at', '<', now()->subDay())->get();
        $old->each->delete();

        return $old->count();
    }

    /** @return Builder<Entry> */
    private static function unsaved(): Builder
    {
        return Entry::query()->withoutGlobalScope(Entry::SAVED)->where('is_new', true);
    }

    /** A new one takes its place at the end of its list with the first save. */
    private function settle(Entry $entry): void
    {
        if ($entry->is_new) {
            $entry->is_new = false;
            $entry->sort_order = $this->lastPosition($entry) + 1;
        }
    }

    /**
     * A copy of an entry (M13.1): a draft in the same language with its own
     * translation group, the same fields, builder content, SEO data, parent
     * and terms; the expiry date and the password are not copied.
     */
    public function duplicate(Entry $source, User $user): Entry
    {
        $type = $this->type($source);

        return DB::transaction(function () use ($source, $user, $type): Entry {
            $entry = new Entry;
            $entry->type = $source->type;
            $entry->locale = $source->locale;
            $entry->translation_group = strtolower((string) Str::ulid());
            $entry->title = (string) __('content.copy_title', ['title' => $source->title]);
            $entry->slug = '';
            $entry->status = EntryStatus::Draft;
            $entry->author_id = $user->id;
            $entry->updated_by = $user->id;
            $entry->parent_id = $source->parent_id;
            $entry->sort_order = $source->sort_order + 1;
            $entry->template = $source->template;
            $entry->collection_id = $source->collection_id;
            $entry->collection_auto = $source->collection_auto;
            $entry->fields = $source->fields;
            $entry->blocks = $source->blocks;
            $entry->seo = $source->seo;
            $entry->page = $source->page;
            $this->paths->assign($entry);
            $this->indexer->fillSearchText($entry, $type);
            $entry->save();

            $terms = [];

            foreach ($source->terms()->get() as $term) {
                $terms[$term->taxonomy][] = $term->id;
            }

            $this->indexer->sync($entry, $type, $terms);
            event(new EntryDuplicated($source, $entry));
            $this->log->log('entry.duplicated', $entry, [...$this->label($entry, $type), 'source' => $source->title], $user);

            return $entry;
        });
    }

    /**
     * The translation of an entry into another language (D-090): a draft copy
     * with the fields, the builder content, the SEO data and the terms in that
     * language, in the same translation group. An existing one is returned.
     */
    public function translate(Entry $source, string $locale, User $user): Entry
    {
        $existing = Entry::query()->where('translation_group', $source->translation_group)->where('locale', $locale)->first();

        if ($existing !== null) {
            return $existing;
        }

        $type = $this->type($source);

        return DB::transaction(function () use ($source, $locale, $user, $type): Entry {
            $entry = new Entry;
            $entry->type = $source->type;
            $entry->locale = $locale;
            $entry->translation_group = $source->translation_group;
            $entry->title = $source->title;
            $entry->slug = '';
            $entry->status = EntryStatus::Draft;
            $entry->author_id = $user->id;
            $entry->updated_by = $user->id;
            // Under the parent's translation, if there is one yet.
            $entry->parent_id = $source->parent_id === null ? null : Entry::query()
                ->where('translation_group', Entry::query()->whereKey($source->parent_id)->value('translation_group'))
                ->where('locale', $locale)->first('id')?->id;
            $entry->sort_order = $source->sort_order;
            $entry->template = $source->template;
            $entry->collection_id = $source->collection_id;
            $entry->collection_auto = $source->collection_auto;
            $entry->fields = $source->fields;
            $entry->blocks = $source->blocks;
            $entry->seo = $source->seo;
            $entry->page = $source->page;
            $this->paths->assign($entry);
            $this->indexer->fillSearchText($entry, $type);
            $entry->save();

            // Each term in the same language, where it is translated already.
            $terms = [];

            foreach ($source->terms()->get() as $term) {
                $translated = Term::query()->where('translation_group', $term->translation_group)->where('locale', $locale)->value('id');

                if (is_string($translated)) {
                    $terms[$term->taxonomy][] = $translated;
                }
            }

            $this->indexer->sync($entry, $type, $terms);
            $this->log->log('entry.translated', $entry, [...$this->label($entry, $type), 'locale' => $locale], $user);

            return $entry;
        });
    }

    public function update(Entry $entry, EntryInput $input, User $user): void
    {
        $type = $this->type($entry);

        DB::transaction(function () use ($entry, $type, $input, $user): void {
            $wasReleased = $entry->status->isReleased();
            $before = $this->revisions->snapshot($entry);

            $this->applyContent($entry, $type, $input->title, $input->slug, $input->fields, $input->parentId);
            [$entry->status, $entry->published_at] = $this->release($type, $input, $entry->published_at);
            $entry->author_id = $input->authorId ?? $entry->author_id;

            if ($input->password !== null) {
                $entry->password = $input->password === false ? null : Hash::make($input->password);
            }

            if ($input->seo !== null) {
                $entry->seo = $input->seo === [] ? null : $input->seo;
            }

            if ($input->access !== null) {
                $page = PageSettings::clean([...($entry->page ?? []), ...$input->access]);
                $entry->page = $page === [] ? null : $page;
            }

            if ($input->expiry !== null) {
                $entry->expires_at = $input->expiry['at'];
                $entry->expiry_redirect = $input->expiry['at'] === null ? null : $input->expiry['redirect'];
            }

            $entry->locked_by = $user->id;
            $entry->locked_at = now();
            $entry->updated_by = $user->id;
            $this->store($entry, $type, $input->terms);

            $published = ! $wasReleased && $entry->status->isReleased();

            if ($published) {
                $this->log->log('entry.published', $entry, $this->label($entry, $type), $user);
            } elseif ($wasReleased && ! $entry->status->isReleased()) {
                $this->log->log('entry.unpublished', $entry, $this->label($entry, $type), $user);
            }

            if ($this->revisions->snapshot($entry) !== $before) {
                $this->revisions->record($entry, $published ? RevisionKind::Publish : RevisionKind::Manual, $user);
            }

            $this->revisions->dropAutosave($entry);
        });
    }

    /**
     * The element tree of the builder, already checked by it. Its files are
     * indexed through EntryExtensions.
     *
     * @param  list<mixed>  $blocks
     * @param  array<string, string|bool>|null  $seo  cleaned by SeoData; null to keep
     * @param  array<string, mixed>|null  $page  cleaned by PageSettings; null to keep
     */
    public function saveBlocks(Entry $entry, array $blocks, User $user, ?array $seo = null, ?array $page = null): void
    {
        $type = $this->type($entry);

        DB::transaction(function () use ($entry, $type, $blocks, $user, $seo, $page): void {
            $entry->updated_by = $user->id;
            $before = $this->revisions->snapshot($entry);
            $entry->blocks = $blocks === [] ? null : $blocks;

            if ($seo !== null) {
                $entry->seo = $seo === [] ? null : $seo;
            }

            if ($page !== null) {
                $entry->page = $page === [] ? null : $page;
            }

            $entry->locked_by = $user->id;
            $entry->locked_at = now();
            $entry->save();
            $this->indexer->sync($entry, $type, null);

            if ($this->revisions->snapshot($entry) !== $before) {
                $this->revisions->record($entry, RevisionKind::Manual, $user);
            }

            $this->revisions->dropAutosave($entry);
        });
    }

    /** The layout the entry picked itself; null: the one of its type. Which ones there are is the builder's matter. */
    public function setTemplate(Entry $entry, ?string $template, User $user): void
    {
        if ($entry->template === $template) {
            return;
        }

        DB::transaction(function () use ($entry, $template, $user): void {
            $entry->template = $template;
            $entry->updated_by = $user->id;
            $entry->save();

            // A new one gets its first revision with its first save.
            if (! $entry->is_new) {
                $this->revisions->record($entry, RevisionKind::Manual, $user);
            }
        });
    }

    /** The content comes back, whether it is published does not change. */
    public function restoreRevision(Entry $entry, EntryRevision $revision, User $user): void
    {
        $type = $this->type($entry);
        $snapshot = $revision->snapshot;

        DB::transaction(function () use ($entry, $type, $snapshot, $user): void {
            $entry->updated_by = $user->id;
            // The parent may be gone by now.
            $parentId = Entry::query()->whereKey($snapshot['parent_id'])->whereNot('status', EntryStatus::Trash)->first('id')?->id;

            $this->applyContent($entry, $type, $snapshot['title'], $snapshot['slug'], $snapshot['fields'], $parentId);
            $entry->template = $snapshot['template'];
            $entry->blocks = $snapshot['blocks'];
            // Revisions from before the SEO panel have none.
            $entry->seo = isset($snapshot['seo']) ? array_filter(Value::map($snapshot['seo']), fn (mixed $value): bool => is_string($value) || is_bool($value)) : null;

            // Its look comes back too; who sees it does not change, like whether it is published.
            if (array_key_exists('page', $snapshot)) {
                $access = ['conditions' => true, 'otherwise' => true];
                $page = [...array_diff_key($snapshot['page'] ?? [], $access), ...array_intersect_key($entry->page ?? [], $access)];
                $entry->page = $page === [] ? null : $page;
            }

            $this->store($entry, $type, $snapshot['terms']);
            $this->revisions->record($entry, RevisionKind::Restore, $user);
            $this->revisions->dropAutosave($entry);
            $this->log->log('entry.revision_restored', $entry, $this->label($entry, $type), $user);
        });
    }

    public function setStatus(Entry $entry, EntryStatus $status, User $user): void
    {
        if ($entry->status === $status || $entry->isTrashed() || ! in_array($status, [EntryStatus::Draft, EntryStatus::Published], true)) {
            return;
        }

        DB::transaction(function () use ($entry, $status, $user): void {
            $entry->updated_by = $user->id;
            $type = $this->type($entry);
            $entry->status = $status;

            if ($status === EntryStatus::Published && ($entry->published_at === null || $entry->published_at->isFuture())) {
                $entry->published_at = now();
            }

            $entry->save();
            $isPublished = $status === EntryStatus::Published;
            $this->revisions->record($entry, $isPublished ? RevisionKind::Publish : RevisionKind::Manual, $user);
            $this->log->log($isPublished ? 'entry.published' : 'entry.unpublished', $entry, $this->label($entry, $type), $user);
        });
    }

    /** "Hidden from search engines" on or off, from the list's bulk actions (M11.2). */
    public function setNoindex(Entry $entry, bool $noindex, User $user): void
    {
        $seo = $entry->seo ?? [];

        if ($noindex) {
            $seo['noindex'] = true;
        } else {
            unset($seo['noindex']);
        }

        $entry->seo = $seo === [] ? null : $seo;
        $entry->updated_by = $user->id;
        $entry->save();
    }

    public function trash(Entry $entry, User $user): void
    {
        if ($entry->isTrashed()) {
            return;
        }

        // Moving the children silently would change their public addresses.
        if ($entry->children()->whereNot('status', EntryStatus::Trash)->exists()) {
            throw ContentException::because('has_children', ['title' => $entry->title]);
        }

        DB::transaction(function () use ($entry, $user): void {
            $entry->status = EntryStatus::Trash;
            $entry->trashed_at = now();
            $entry->path = null;
            $entry->save();
            $this->log->log('entry.trashed', $entry, $this->label($entry, $this->type($entry)), $user);
        });
    }

    /** Comes back as a draft, so nothing appears on the site by accident. */
    public function untrash(Entry $entry, User $user): void
    {
        if (! $entry->isTrashed()) {
            return;
        }

        DB::transaction(function () use ($entry, $user): void {
            $entry->status = EntryStatus::Draft;
            $entry->trashed_at = null;

            if ($entry->parent_id !== null && $entry->parent?->isTrashed() !== false) {
                $entry->parent_id = null;
            }

            $this->paths->assign($entry);
            $entry->save();
            $this->log->log('entry.untrashed', $entry, $this->label($entry, $this->type($entry)), $user);
        });
    }

    public function delete(Entry $entry, ?User $user): void
    {
        DB::transaction(function () use ($entry, $user): void {
            $this->log->log('entry.deleted', $entry, $this->label($entry, $this->schema->get()->type($entry->type)), $user);
            // Children of a trashed entry are in the trash as well.
            Entry::query()->where('parent_id', $entry->id)->update(['parent_id' => null]);
            $entry->delete();
        });
    }

    /** Puts the entry under the parent, before the given sibling or to the end. */
    public function move(Entry $entry, ?Entry $parent, ?string $beforeId): void
    {
        $type = $this->type($entry);

        DB::transaction(function () use ($entry, $type, $parent, $beforeId): void {
            $this->ensureValidParent($entry, $type, $parent?->id);
            $oldPath = $entry->path;

            if ($entry->parent_id !== $parent?->id) {
                $entry->parent_id = $parent?->id;
                $this->paths->assign($entry);
                $entry->save();
                $this->paths->moved($entry, $oldPath);
            }

            /** @var list<string> $siblings */
            $siblings = Entry::query()
                ->where('type', $entry->type)
                ->where('parent_id', $parent?->id)
                ->whereNot('status', EntryStatus::Trash)
                ->whereKeyNot($entry->id)
                ->orderBy('sort_order')
                ->orderBy('title')
                ->pluck('id')
                ->all();
            $position = $beforeId === null ? false : array_search($beforeId, $siblings, true);
            array_splice($siblings, $position === false ? count($siblings) : $position, 0, [$entry->id]);

            foreach ($siblings as $order => $id) {
                Entry::query()->toBase()->where('id', $id)->update(['sort_order' => $order]);
            }
        });
    }

    /** Called by the scheduler. */
    public function publishDue(): int
    {
        $due = Entry::query()
            ->where('status', EntryStatus::Scheduled)
            ->where('published_at', '<=', now())
            ->get();

        foreach ($due as $entry) {
            $entry->status = EntryStatus::Published;
            $entry->save();
            $this->log->log('entry.published', $entry, $this->label($entry, $this->schema->get()->type($entry->type)));
        }

        return $due->count();
    }

    /**
     * Words replaced in an entry (M13.2): the change is made by the caller,
     * this keeps the search text, the indexes and the history in step. The
     * state before goes into the history first when it is not there yet, so
     * it can be brought back. Returns whether anything changed.
     *
     * @param  Closure(Entry): void  $change
     */
    public function replaceText(Entry $entry, Closure $change, User $user): bool
    {
        $type = $this->type($entry);

        return DB::transaction(function () use ($entry, $change, $user, $type): bool {
            $before = $this->revisions->snapshot($entry);
            $change($entry);

            if ($this->revisions->snapshot($entry) === $before) {
                return false;
            }

            $latest = $entry->revisions()->whereNot('kind', RevisionKind::Autosave)->latest('created_at')->latest('id')->first();

            if ($latest?->snapshot !== $before) {
                $this->revisions->recordSnapshot($entry, $before, RevisionKind::Manual, $user);
            }

            $entry->updated_by = $user->id;
            $this->indexer->fillSearchText($entry, $type);
            $entry->save();
            $this->indexer->sync($entry, $type, null);
            $this->revisions->record($entry, RevisionKind::Manual, $user);
            $this->log->log('entry.replaced', $entry, $this->label($entry, $type), $user);

            return true;
        });
    }

    /**
     * New addresses for the entries of a type in a language whose list got
     * another address part (M13.3): the top ones, their children follow.
     * The old addresses are remembered, so they lead to the new ones.
     */
    public function reprefix(ContentType $type, string $locale): int
    {
        $roots = Entry::query()->where('type', $type->key)->where('locale', $locale)->whereNull('parent_id')->whereNotNull('path')->get();

        foreach ($roots as $entry) {
            DB::transaction(function () use ($entry): void {
                $old = $entry->path;
                $this->paths->assign($entry);
                $entry->timestamps = false;
                $entry->save();
                $this->paths->moved($entry, $old);
            });
        }

        return $roots->count();
    }

    /**
     * The entries past their expiry date go back to draft (M13.1, every
     * minute); with a target, their old address leads there.
     */
    public function expireDue(): int
    {
        $due = Entry::query()
            ->whereIn('status', [EntryStatus::Published, EntryStatus::Private, EntryStatus::Scheduled])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($due as $entry) {
            $path = $this->urls->isPicked($entry, 'content.home') ? null : $this->urls->entry($entry);
            $target = $entry->expiry_redirect;
            $entry->status = EntryStatus::Draft;
            $entry->expires_at = null;
            $entry->expiry_redirect = null;
            $entry->save();
            $this->log->log('entry.expired', $entry, $this->label($entry, $this->schema->get()->type($entry->type)));

            if ($path !== null && $target !== null && $target !== '') {
                event(new EntryExpired($path, $target));
            }
        }

        return $due->count();
    }

    public function emptyTrash(int $days): int
    {
        $old = Entry::query()->where('status', EntryStatus::Trash)->where('trashed_at', '<', now()->subDays($days))->get();

        foreach ($old as $entry) {
            $this->delete($entry, null);
        }

        return $old->count();
    }

    /** @param array<string, mixed> $fields */
    private function applyContent(Entry $entry, ContentType $type, string $title, string $slug, array $fields, ?string $parentId): void
    {
        $parentId = $type->hierarchical ? $parentId : null;
        $this->ensureValidParent($entry, $type, $parentId);

        $entry->title = $title;
        $entry->slug = $slug;
        $entry->parent_id = $parentId;
        $entry->fields = $fields;
    }

    /** @param array<string, list<string>> $terms */
    private function store(Entry $entry, ContentType $type, array $terms): void
    {
        $oldPath = $entry->getOriginal('path');
        $this->settle($entry);
        $this->paths->assign($entry);
        $this->indexer->fillSearchText($entry, $type);
        $entry->save();
        $this->indexer->sync($entry, $type, $terms);
        $this->paths->moved($entry, is_string($oldPath) ? $oldPath : null);
    }

    /** @return array{EntryStatus, CarbonImmutable|null} */
    private function release(ContentType $type, EntryInput $input, ?\DateTimeInterface $current): array
    {
        $date = $input->publishedAt;

        if (! $input->status->isReleased()) {
            return [EntryStatus::Draft, $date];
        }

        if (! $type->supports('scheduling')) {
            $date = $current === null ? null : CarbonImmutable::instance($current);
        }

        $date ??= CarbonImmutable::now();

        if ($input->status === EntryStatus::Private) {
            return [EntryStatus::Private, $date];
        }

        // The date decides: a past one cannot wait, a future one has to.
        return [$date->isFuture() ? EntryStatus::Scheduled : EntryStatus::Published, $date];
    }

    private function ensureValidParent(Entry $entry, ContentType $type, ?string $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        $parent = Entry::query()->find($parentId);

        if (! $type->hierarchical
            || $parent === null
            || $parent->type !== $entry->type
            || $parent->locale !== $entry->locale
            || $parent->isTrashed()
        ) {
            throw ContentException::because('bad_parent');
        }

        for ($ancestor = $parent; $ancestor !== null; $ancestor = $ancestor->parent) {
            if ($ancestor->id === $entry->id) {
                throw ContentException::because('own_child');
            }
        }
    }

    private function lastPosition(Entry $entry): int
    {
        $last = Entry::query()->where('type', $entry->type)->where('parent_id', $entry->parent_id)->max('sort_order');

        return is_numeric($last) ? (int) $last : 0;
    }

    private function type(Entry $entry): ContentType
    {
        return $this->schema->get()->type($entry->type) ?? throw ContentException::because('unknown_type', ['type' => $entry->type]);
    }

    /** @return array{name: string, type: string} */
    private function label(Entry $entry, ?ContentType $type): array
    {
        return ['name' => $entry->title, 'type' => $type->singular ?? $entry->type];
    }
}
