<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Access\ContentScope;
use App\Content\Conditions\ConditionOptions;
use App\Content\ContentException;
use App\Content\Entries\Collections;
use App\Content\Entries\EntryExtensions;
use App\Content\Entries\EntryForm;
use App\Content\Entries\EntryList;
use App\Content\Entries\EntryLock;
use App\Content\Entries\EntryService;
use App\Content\Entries\EntryTree;
use App\Content\Entries\Revisions;
use App\Content\Fields\FieldSet;
use App\Content\Fields\TextElements;
use App\Content\Http\Requests\AutosaveRequest;
use App\Content\Http\Requests\EntryRequest;
use App\Content\Locales;
use App\Content\Menus\Menu;
use App\Content\Menus\MenuItem;
use App\Content\Menus\MenuService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The route bindings make sure that the entry belongs to the type. */
class EntryController
{
    /** How many entries the chooser gets at once. */
    private const int BROWSED = 50;

    public function __construct(
        private readonly EntryService $entries,
        private readonly EntryLock $lock,
        private readonly Revisions $revisions,
        private readonly Locales $locales,
        private readonly EntryExtensions $extensions,
        private readonly Collections $collections,
    ) {}

    public function index(Request $request, ContentType $contentType, EntryList $list, EntryTree $tree, EntryForm $form): Response
    {
        Gate::authorize($contentType->capability('view'));
        $user = $this->user($request);
        // A branch would have holes for somebody who only sees some of it.
        $hierarchical = $contentType->hierarchical && ! ContentScope::isLimited($user);
        $asTree = $hierarchical && $request->string('view')->toString() === 'tree';

        // Pages are looked for by their names, everything else by what is new.
        $order = $contentType->hierarchical ? ['sort' => 'title', 'direction' => 'asc'] : ['sort' => 'updated_at', 'direction' => 'desc'];
        $collection = strtolower($request->string('collection')->toString());

        $filters = [
            'search' => $request->string('search')->trim()->limit(100, '')->toString(),
            'status' => $request->string('status')->toString(),
            'term' => $request->string('term')->toString(),
            'author' => $request->integer('author'),
            'from' => $this->date($request, 'from'),
            'to' => $this->date($request, 'to'),
            'sort' => $request->string('sort', $order['sort'])->toString(),
            'direction' => $request->string('direction', $order['direction'])->toString(),
            'show' => in_array($request->query('show'), ['not_in_menu', 'noindex'], true) ? (string) $request->query('show') : '',
            // One that was deleted since (in a kept filter) filters nothing.
            'collection' => $collection === Collections::NONE || $this->collections->has($contentType, $collection) ? $collection : '',
            // Each language on its own (MULTILINGUAL.md 3.): the default one first.
            'locale' => $this->locale($request),
        ];

        return Inertia::render('content/Index', [
            'type' => [
                'key' => $contentType->key,
                'singular' => $contentType->singular,
                'plural' => $contentType->plural,
                'hierarchical' => $hierarchical,
                'public' => $contentType->public,
            ],
            'filters' => $filters,
            'order' => $order,
            'collections' => $this->collections->of($contentType),
            'automaticCollections' => $this->collections->automatic($contentType),
            'collectionCounts' => (object) $this->collections->counts($contentType, $filters['locale'], $user),
            'savedFilters' => SavedFilterController::of($contentType, $user),
            'counts' => $list->countByStatus($contentType, $filters['locale'], $user),
            'languages' => $this->locales->isMultilingual() ? $this->locales->options() : [],
            'columns' => array_map(
                fn (string $key, $field): array => ['key' => $key, 'label' => $field->label],
                array_keys($contentType->indexedFields()),
                $contentType->indexedFields(),
            ),
            // Of modules, e.g. the price of a product (EntryExtensions).
            'moduleColumns' => $this->extensions->listColumns($contentType->key),
            'taxonomies' => $form->taxonomies($contentType, $user, $filters['locale']),
            'authors' => $contentType->supports('author')
                ? User::query()->whereIn('id', Entry::query()->where('type', $contentType->key)->distinct()->select('author_id'))->orderBy('name')->get(['id', 'name'])
                : [],
            'entries' => $asTree ? null : $this->page($list, $contentType, $filters, $user),
            'tree' => $asTree ? $this->tree($tree, $contentType, $filters['locale'], $user) : null,
            'can' => [
                'create' => $user->hasCapability($contentType->capability('create')),
                'publish' => $user->hasCapability($contentType->capability('publish')),
                'delete' => $user->hasCapability($contentType->capability('delete')),
                'arrange' => $this->mayArrange($contentType, $user),
                'manage_collections' => Collections::mayManage($contentType, $user),
                'share_filters' => $user->hasCapability(SavedFilterController::SHARE),
            ],
        ]);
    }

    public function store(Request $request, ContentType $contentType): RedirectResponse
    {
        Gate::authorize($contentType->capability('create'));
        // Straight into the editor: the title is asked there.
        $entry = $this->entries->start($contentType, $this->user($request), $this->locale($request));
        $collection = strtolower($request->string('collection')->toString());

        // Started while one collection is shown: it goes into that.
        if ($this->collections->has($contentType, $collection)) {
            $this->collections->assign([$entry->id], $collection);
        }

        return redirect()->route('content.edit', [$contentType->key, $entry]);
    }

    /** "Fordítás készítése": a draft copy in the other language, or the one there is. */
    public function translate(Request $request, ContentType $contentType, Entry $entry): RedirectResponse
    {
        Gate::authorize($contentType->capability('create'));
        Gate::authorize('copy', $entry);
        $request->validate(['locale' => ['required', 'string', 'in:'.implode(',', array_diff($this->locales->all(), [$entry->locale]))]]);

        $translation = $this->entries->translate($entry, $request->string('locale')->toString(), $this->user($request));

        return redirect()->route('content.edit', [$contentType->key, $translation]);
    }

    /** A draft copy of the entry (M13.1), opened in the editor. */
    public function duplicate(Request $request, ContentType $contentType, Entry $entry): RedirectResponse
    {
        Gate::authorize($contentType->capability('create'));
        Gate::authorize('copy', $entry);
        $copy = $this->entries->duplicate($entry, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('content.duplicated')]);

        return redirect()->route('content.edit', [$contentType->key, $copy]);
    }

    /**
     * @return list<array{code: string, name: string, current: bool, id: string|null, title: string|null, status: string|null, can_create: bool}>
     */
    private function translations(Entry $entry, bool $canCreate): array
    {
        if (! $this->locales->isMultilingual()) {
            return [];
        }

        $versions = Entry::query()->where('translation_group', $entry->translation_group)->whereNot('status', EntryStatus::Trash)
            ->get(['id', 'locale', 'title', 'status'])->keyBy('locale');

        return array_map(fn (array $language): array => [
            ...$language,
            'current' => $language['code'] === $entry->locale,
            'id' => $versions[$language['code']]->id ?? null,
            'title' => $versions[$language['code']]->title ?? null,
            'status' => isset($versions[$language['code']]) ? $versions[$language['code']]->status->value : null,
            'can_create' => $canCreate,
        ], $this->locales->options());
    }

    /** The language asked for, if the site has it; else the default one. */
    private function locale(Request $request): string
    {
        $wanted = $request->string('locale')->toString();

        return $this->locales->has($wanted) ? $wanted : $this->locales->default();
    }

    public function edit(Request $request, ContentType $contentType, Entry $entry, EntryForm $form): Response|RedirectResponse
    {
        if ($entry->isTrashed()) {
            return redirect()->route('content.index', [$contentType->key, 'status' => 'trash']);
        }

        Gate::authorize('update', $entry);
        $user = $this->user($request);
        $autosave = $this->revisions->findAutosave($entry);
        // The builder's autosave only changes the element tree, there is nothing to offer here.
        $autosave = $autosave?->isBuilderAutosave() === true ? null : $autosave;
        $snapshot = $this->revisions->snapshot($entry);

        return Inertia::render('content/Edit', [
            'type' => $form->definition($contentType, $user),
            'entry' => $form->entry($contentType, $entry, $user),
            'autosave' => $autosave === null ? null : [
                'saved_at' => $autosave->created_at->toIso8601String(),
                'user' => $autosave->user?->name,
                'values' => $form->values($contentType, $autosave->snapshot, $user),
            ],
            'lockedBy' => $this->lock->acquire($entry, $user)?->name,
            'parents' => $form->parents($contentType, $entry),
            'taxonomies' => $form->taxonomies($contentType, $user, $entry->locale),
            'authors' => $contentType->supports('author') && $user->hasCapability($contentType->capability('edit_others'))
                ? User::query()->orderBy('name')->get(['id', 'name'])
                : [],
            'linked' => (object) $form->linkedEntries($autosave === null ? [$snapshot] : [$snapshot, $autosave->snapshot]),
            'media' => (object) $form->linkedMedia($autosave === null ? [$snapshot] : [$snapshot, $autosave->snapshot]),
            'referencedBy' => $entry->referencingEntries()->limit(20)->get(['entries.id', 'title', 'type'])
                ->unique('id')
                ->map(fn (Entry $other): array => [...$form->option($other), 'url' => route('content.edit', [$other->type, $other->id], false)])
                ->values(),
            'actions' => $this->extensions->editorActions($contentType, $entry, $user),
            'panels' => $this->extensions->editorPanels($contentType, $entry, $user),
            // "Menübe" (M11.2): the menus of the entry's language and where the entry is already.
            'menus' => $user->hasCapability('menus.manage') && $contentType->public ? $this->menus($entry) : null,
            // The language versions (MULTILINGUAL.md 3.); empty on a one-language site.
            'translations' => $this->translations($entry, $user->hasCapability($contentType->capability('create'))),
            'isNew' => $entry->is_new,
            'collections' => $this->collections->of($contentType),
            'collection' => $this->collections->around($contentType, [$entry->id])[$entry->id] ?? null,
            'pinned' => DB::table('entry_pins')->where('user_id', $user->id)->where('entry_id', $entry->id)->exists(),
            'can' => [
                'publish' => $user->can('publish', $entry),
                'create' => $user->hasCapability($contentType->capability('create')),
                'delete' => $user->can('delete', $entry),
                // The canonical address of the SEO panel is the developer's.
                'canonical' => $user->hasCapability('developer.fields'),
            ],
            // Who sees its page (D-166): the developer's.
            'conditionOptions' => $contentType->public && $user->hasCapability('developer.fields') ? app(ConditionOptions::class)->all() : null,
            // Elements of the builder in the texts (D-175), in the language of the entry; null where the user cannot set them.
            'textElements' => app(TextElements::class)->allows($user) ? $entry->locale : null,
            'siteLocales' => app(Locales::class)->options(),
            // For the search result preview of the SEO panel.
            'site' => ['name' => app(Settings::class)->string('site.name'), 'url' => rtrim(config()->string('app.url'), '/')],
        ]);
    }

    public function update(EntryRequest $request, ContentType $contentType, Entry $entry, FieldSet $fieldSet, SiteTime $time): RedirectResponse
    {
        $user = $this->user($request);
        $this->ensureNotLocked($entry, $user);

        $this->attempt(fn () => $this->entries->update($entry, $request->entryInput($fieldSet, $time), $user), 'parent_id');

        return $this->done(match ($entry->status) {
            EntryStatus::Draft => 'content.saved_draft',
            EntryStatus::Scheduled => 'content.saved_scheduled',
            default => 'content.saved',
        });
    }

    public function autosave(AutosaveRequest $request, ContentType $contentType, Entry $entry, FieldSet $fieldSet, SiteTime $time): JsonResponse
    {
        $user = $this->user($request);
        $this->ensureNotLocked($entry, $user);

        $input = $request->entryInput($fieldSet, $time);
        $this->entries->keep($entry, $input->title);

        return response()->json([
            'saved_at' => $this->revisions->autosave($entry, $input, $user)->created_at->toIso8601String(),
        ]);
    }

    public function discardAutosave(ContentType $contentType, Entry $entry): RedirectResponse
    {
        Gate::authorize('update', $entry);
        $this->revisions->dropAutosave($entry);

        return back();
    }

    /** Asked regularly by an open editor. "force" takes the entry over. */
    public function lock(Request $request, ContentType $contentType, Entry $entry): JsonResponse
    {
        Gate::authorize('update', $entry);

        return response()->json([
            'locked_by' => $this->lock->acquire($entry, $this->user($request), $request->boolean('force'))?->name,
        ]);
    }

    public function unlock(Request $request, ContentType $contentType, Entry $entry): JsonResponse
    {
        $this->lock->release($entry, $this->user($request));

        return response()->json(['locked_by' => null]);
    }

    public function move(Request $request, ContentType $contentType, Entry $entry): RedirectResponse
    {
        abort_unless($this->mayArrange($contentType, $this->user($request)), 403);
        $input = $request->validate(['parent_id' => ['nullable', 'ulid'], 'before_id' => ['nullable', 'ulid']]);
        $parent = isset($input['parent_id']) ? Entry::query()->where('type', $contentType->key)->findOrFail(strtolower(Value::string($input['parent_id']))) : null;

        $this->attempt(fn () => $this->entries->move($entry, $parent, isset($input['before_id']) ? strtolower(Value::string($input['before_id'])) : null), 'move');

        return back();
    }

    /** One or more entries from the list. */
    public function bulk(Request $request, ContentType $contentType): RedirectResponse
    {
        $input = $request->validate([
            'action' => ['required', Rule::in(['publish', 'draft', 'trash', 'restore', 'delete', 'noindex', 'index', 'collect'])],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['ulid'],
        ]);
        $collection = $input['action'] === 'collect' ? CollectionController::chosen($request, $contentType) : null;
        $user = $this->user($request);
        $entries = Entry::query()
            ->where('type', $contentType->key)
            ->whereKey($input['ids'])
            ->get()
            // Children first, so a whole branch can go to the trash at once.
            ->sortByDesc(fn (Entry $entry): int => substr_count((string) $entry->path, '/'));
        $ability = match ($input['action']) {
            'publish', 'draft' => 'publish',
            'noindex', 'index', 'collect' => 'update',
            default => 'delete',
        };

        foreach ($entries as $entry) {
            Gate::authorize($ability, $entry);
        }

        if ($input['action'] === 'collect') {
            $this->collections->assign(Value::strings($entries->pluck('id')->all()), $collection);

            return $this->done($collection === null ? 'content.bulk_uncollect' : 'content.bulk_collect');
        }

        $this->attempt(function () use ($entries, $input, $user, $contentType): void {
            foreach ($entries as $entry) {
                match ($input['action']) {
                    'publish' => $this->publish($contentType, $entry, $user),
                    'draft' => $this->entries->setStatus($entry, EntryStatus::Draft, $user),
                    'trash' => $this->entries->trash($entry, $user),
                    'restore' => $this->entries->untrash($entry, $user),
                    'noindex' => $this->entries->setNoindex($entry, true, $user),
                    'index' => $this->entries->setNoindex($entry, false, $user),
                    default => $entry->isTrashed() ? $this->entries->delete($entry, $user) : null,
                };
            }
        }, 'bulk');

        return $this->done('content.bulk_'.Value::string($input['action']));
    }

    /** From the editor, where there is no page to go back to. */
    public function destroy(Request $request, ContentType $contentType, Entry $entry): RedirectResponse
    {
        Gate::authorize('delete', $entry);
        $this->attempt(fn () => $this->entries->trash($entry, $this->user($request)), 'trash');
        $this->done('content.bulk_trash');

        return redirect()->route('content.index', $contentType->key);
    }

    /** For the pickers of the relation and link fields. */
    public function lookup(Request $request, SchemaRepository $schema, EntryList $list, EntryForm $form): JsonResponse
    {
        $user = $this->user($request);
        // Only types that exist: a switched-off one is not searched.
        $known = array_keys($schema->get()->types);
        $wanted = array_intersect(array_filter($request->array('types'), is_string(...)), $known);
        $types = array_filter(
            $wanted === [] ? $known : $wanted,
            fn (string $type): bool => $user->hasCapability($schema->get()->type($type)?->capability('view') ?? "entries.{$type}.view"),
        );
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $query = Entry::query()->whereIn('type', $types)->whereNot('status', EntryStatus::Trash);

        // The palette opens what it finds in the editor; a link may point to anything.
        if ($request->boolean('own')) {
            app(ContentScope::class)->restrict($query, $user);
        }

        if ($search !== '') {
            $list->search($query, $search);
        }

        // The titles of entries already chosen (a list's hand-picked ones), by their ids.
        $ids = array_slice(array_values(array_filter($request->array('ids'), is_string(...))), 0, 50);

        if ($ids !== []) {
            $query->whereKey($ids);
        }

        return response()->json([
            'entries' => $query->orderByDesc('updated_at')->limit($ids === [] ? 20 : 50)->get(['id', 'title', 'type', 'path', 'locale', 'translation_group'])
                ->map(fn (Entry $entry): array => [...$form->option($entry), 'public' => app(PublicUrls::class)->entry($entry), 'url' => route('content.edit', [$entry->type, $entry->id], false)]),
        ]);
    }

    /**
     * For the chooser of a page or an entry: its types with their counts, and
     * one page of one type's list. Pages by title, everything else newest first.
     */
    public function browse(Request $request, SchemaRepository $schema, EntryList $list, EntryForm $form, PublicUrls $urls): JsonResponse
    {
        $user = $this->user($request);
        $asked = array_filter($request->array('types'), is_string(...));
        // With no type asked for, those a link can point to.
        $types = array_filter(
            $schema->get()->types,
            fn (ContentType $type): bool => ($asked === [] ? $type->public && $type->access === null : in_array($type->key, $asked, true))
                && $user->hasCapability($type->capability('view')),
        );
        $all = fn (): Builder => Entry::query()->whereIn('type', array_map(fn (ContentType $type): string => $type->key, $types))->whereNot('status', EntryStatus::Trash);
        /** @var array<string, int> $counts */
        $counts = $all()->toBase()->selectRaw('type, count(*) as entries')->groupBy('type')->pluck('entries', 'type')->all();
        $tabs = array_values(array_map(fn (ContentType $type): array => ['key' => $type->key, 'label' => $type->plural, 'count' => (int) ($counts[$type->key] ?? 0)], $types));
        $filled = array_values(array_filter($tabs, fn (array $tab): bool => $tab['count'] > 0));
        $key = $request->string('type')->toString();
        $chosen = array_find($types, fn (ContentType $type): bool => $type->key === $key)
            ?? array_find($types, fn (ContentType $type): bool => $type->key === ($filled[0]['key'] ?? null));

        if ($chosen === null) {
            return response()->json(['types' => $tabs, 'type' => null, 'entries' => [], 'more' => false]);
        }

        $query = $all()->where('type', $chosen->key);
        $search = $request->string('q')->trim()->limit(100, '')->toString();

        if ($search !== '') {
            $list->search($query, $search);
        }

        $chosen->hierarchical ? $query->orderBy('title')->orderBy('id') : $query->orderByRaw('coalesce(published_at, created_at) desc, id desc');
        $found = $query->offset(max(0, min(100000, $request->integer('offset'))))->limit(self::BROWSED + 1)
            ->get(['id', 'title', 'type', 'path', 'locale', 'translation_group', 'status']);

        return response()->json([
            'types' => $tabs,
            'type' => $chosen->key,
            'entries' => $found->take(self::BROWSED)->map(fn (Entry $entry): array => [
                ...$form->option($entry),
                'public' => $urls->entry($entry),
                'status' => $entry->status->value,
                'locale' => $this->locales->isMultilingual() ? $entry->locale : null,
            ])->values(),
            'more' => $found->count() > self::BROWSED,
        ]);
    }

    /** A list that skips the editor must not publish what it would refuse. */
    private function publish(ContentType $type, Entry $entry, User $user): void
    {
        $fieldSet = app(FieldSet::class);
        $asDeveloper = $user->hasCapability('developer.fields');
        $checks = $fieldSet->rules($type->fields, $asDeveloper, strict: true);
        $values = json_decode((string) json_encode(['fields' => $fieldSet->toForm($type->fields, $entry->fields, $asDeveloper)]), true);

        if (validator((array) $values, $checks['rules'])->fails()) {
            throw ContentException::because('incomplete', ['title' => $entry->title]);
        }

        $this->entries->setStatus($entry, EntryStatus::Published, $user);
    }

    /**
     * @param  array{search: string, status: string, term: string, author: int, from: string, to: string, sort: string, direction: string, locale: string, show: string, collection: string}  $filters
     * @return array<string, mixed>
     */
    private function page(EntryList $list, ContentType $type, array $filters, User $user): array
    {
        $page = $list->paginate($type, $filters, $user);
        /** @var list<string> $ids */
        $ids = array_column($page->items(), 'id');
        $values = $list->indexedValues($type, $ids);
        $collections = $this->collections->around($type, $ids);
        $ofModules = $this->extensions->listValues($type->key, array_values($page->items()));
        $translations = $this->locales->isMultilingual() ? $list->translations(array_values(array_unique(array_map(fn (Entry $entry): string => $entry->translation_group, $page->items())))) : [];

        return [
            ...Value::map($page->toArray()),
            'data' => array_map(fn (Entry $entry): array => [
                ...$this->row($type, $entry, $user),
                'collection' => $collections[$entry->id] ?? null,
                'author' => $entry->author?->name,
                'editor' => $entry->editor?->name,
                'noindex' => $entry->noindex,
                'published_at' => $entry->published_at?->toIso8601String(),
                'updated_at' => $entry->updated_at->toIso8601String(),
                'locked_by' => $this->lock->heldByOther($entry, $user)?->name,
                'has_password' => $entry->password !== null,
                'values' => (object) [...$values[$entry->id] ?? [], ...$ofModules[$entry->id] ?? []],
                'translations' => (object) array_diff_key($translations[$entry->translation_group] ?? [], [$filters['locale'] => true]),
            ], $page->items()),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function tree(EntryTree $tree, ContentType $type, string $locale, User $user): array
    {
        $rows = $tree->of($type->key, locale: $locale);
        $collections = $this->collections->around($type, array_map(fn (array $row): string => $row['entry']->id, $rows));

        return array_map(fn (array $row): array => [
            ...$this->row($type, $row['entry'], $user),
            'collection' => $collections[$row['entry']->id] ?? null,
            'parent_id' => $row['entry']->parent_id,
            'depth' => $row['depth'],
        ], $rows);
    }

    /** @return list<array{id: string, name: string, contains: bool, items: list<array{id: string, label: string, depth: int}>}> */
    private function menus(Entry $entry): array
    {
        /** @var list<array{id: string, name: string, contains: bool, items: list<array{id: string, label: string, depth: int}>}> $menus */
        $menus = Menu::query()->where('locale', $entry->locale)->orderBy('name')->with(['items.entry:id,title', 'items.term:id,name'])->get()
            ->map(function (Menu $menu) use ($entry): array {
                $items = $menu->items->sortBy('sort_order');
                $children = $items->groupBy(fn (MenuItem $item): string => $item->parent_id ?? '');
                $flat = [];
                $walk = function (string $parent, int $depth) use (&$walk, &$flat, $children): void {
                    /** @var MenuItem $item */
                    foreach ($children->get($parent, collect()) as $item) {
                        $label = $item->label ?? ($item->entry !== null ? $item->entry->title : null) ?? ($item->term !== null ? $item->term->name : null) ?? $item->url ?? $item->type_key ?? '–';
                        $flat[] = ['id' => $item->id, 'label' => (string) $label, 'depth' => $depth];

                        if ($depth < MenuService::MAX_DEPTH) {
                            $walk($item->id, $depth + 1);
                        }
                    }
                };
                $walk('', 1);

                return ['id' => $menu->id, 'name' => $menu->name, 'contains' => $items->contains('entry_id', $entry->id), 'items' => $flat];
            })->values()->all();

        return $menus;
    }

    /** @return array<string, mixed> */
    private function row(ContentType $type, Entry $entry, User $user): array
    {
        $canEdit = $user->can('update', $entry);

        return [
            'id' => $entry->id,
            'title' => $entry->title,
            'path' => $entry->path,
            'status' => $entry->status->value,
            'can_edit' => $canEdit,
            // Of modules, e.g. "Edit with Builder" (EntryExtensions).
            'actions' => $canEdit && $entry->status !== EntryStatus::Trash ? $this->extensions->listActions($type, $entry, $user) : [],
        ];
    }

    private function mayArrange(ContentType $type, User $user): bool
    {
        // Moving a page changes the address of everything below it.
        return $type->hierarchical
            && ! ContentScope::isLimited($user)
            && $user->hasCapability($type->capability('edit_others'))
            && $user->hasCapability($type->capability('publish'));
    }

    private function ensureNotLocked(Entry $entry, User $user): void
    {
        $other = $this->lock->heldByOther($entry, $user);

        if ($other !== null) {
            throw ValidationException::withMessages(['lock' => __('content.errors.locked', ['name' => $other->name])]);
        }
    }

    private function attempt(callable $action, string $errorKey): void
    {
        try {
            $action();
        } catch (ContentException $exception) {
            throw ValidationException::withMessages([$errorKey => $exception->getMessage()]);
        }
    }

    private function date(Request $request, string $key): string
    {
        $value = $request->string($key)->toString();

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : abort(401);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return back();
    }
}
