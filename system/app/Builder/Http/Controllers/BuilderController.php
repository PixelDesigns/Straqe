<?php

declare(strict_types=1);

namespace App\Builder\Http\Controllers;

use App\Builder\Blocks\BlockTree;
use App\Builder\Blocks\BlockValidator;
use App\Builder\Blocks\BuilderMedia;
use App\Builder\Blocks\BuilderSections;
use App\Builder\Blocks\ClientTree;
use App\Builder\Design\DesignSystem;
use App\Builder\Design\StyleClasses;
use App\Builder\Elements\ElementDefinition;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Media\VideoPoster;
use App\Builder\Media\YoutubeLists;
use App\Builder\Rendering\ShownPage;
use App\Builder\Styles\StyleCompiler;
use App\Builder\Templates\BreadcrumbMarkup;
use App\Builder\Templates\DynamicData;
use App\Builder\Templates\EmbedMarkup;
use App\Builder\Templates\LanguageMarkup;
use App\Builder\Templates\MenuMarkup;
use App\Builder\Templates\QueryRunner;
use App\Builder\Templates\ShareTarget;
use App\Builder\Templates\SocialMarkup;
use App\Builder\Templates\TemplatePreview;
use App\Content\Conditions\ConditionOptions;
use App\Content\Embeds\Embeds;
use App\Content\Entries\EntryLock;
use App\Content\Entries\EntryService;
use App\Content\Entries\PageSettings;
use App\Content\Entries\Revisions;
use App\Content\Entries\SeoData;
use App\Content\Fields\MediaLibrary;
use App\Content\Locales;
use App\Content\Menus\Menu;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Media\Library\FolderService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The builder of one entry. Only developers in M4.1 (the route checks it). */
class BuilderController
{
    public function __construct(
        private readonly EntryService $entries,
        private readonly Revisions $revisions,
        private readonly EntryLock $lock,
        private readonly BuilderMedia $media,
        private readonly ElementRegistry $elements,
    ) {}

    public function edit(Request $request, ContentType $contentType, Entry $entry, DesignSystem $design, StyleClasses $classes, BuilderSections $sections, TemplatePreview $preview): Response
    {
        $this->authorize($contentType, $entry);
        // The editor saves a new one first.
        abort_if($entry->is_new, 404);
        // The canvas shows the entry in its own language: menus, lists, addresses.
        $locales = app(Locales::class);
        $locales->use($entry->locale);
        $asDeveloper = $this->user($request)->hasCapability('developer.builder');
        // A template of a content type is shown with one of its entries.
        $template = $preview->describe($entry);
        $sample = $locales->drawing(fn (): array => $preview->sample($entry, null));
        // The page between its header and footer; those of the builder itself stand alone.
        $frameType = $contentType->access === null ? $contentType->key : $template['type'] ?? null;
        $frames = $frameType !== null ? array_filter([
            'header' => $sections->frameFor('header', $frameType, publishedOnly: false),
            'footer' => $sections->frameFor('footer', $frameType, publishedOnly: false),
        ]) : [];
        $frameTrees = array_map(fn (Entry $frame): array => ['id' => $frame->id, 'title' => $frame->title, 'blocks' => $frame->blocks ?? []], $frames);
        $user = $this->user($request);
        /** @var list<array<string, mixed>> $blocks */
        $blocks = $entry->blocks ?? [];
        $autosave = $this->revisions->findAutosave($entry);
        /** @var list<array<string, mixed>> $frameBlocks */
        $frameBlocks = array_merge([], ...array_column($frameTrees, 'blocks'));
        /** @var list<array<string, mixed>>|null $autosaved */
        $autosaved = $autosave !== null && $autosave->isBuilderAutosave() && $autosave->snapshot['blocks'] !== $entry->blocks
            ? ($autosave->snapshot['blocks'] ?? [])
            : null;
        $content = $sample['content'];
        // "Related" and "without this one" are about the entry the canvas shows: the sample of a template, or the page itself.
        $shown = $sample['id'] !== null ? Entry::query()->find($sample['id']) : ($contentType->access === null ? $entry : null);
        $queryResults = $locales->drawing(fn (): array => app(QueryRunner::class)->run([...$blocks, ...($autosaved ?? []), ...$frameBlocks], $preview->archive($entry)['list'] ?? null, $shown));
        $embedded = [
            ...$sections->treesFor([...$blocks, ...$frameBlocks, ...($autosaved ?? []), ...$content]),
            ...($template === null ? [] : [BuilderSections::CONTENT => $content]),
        ];

        return Inertia::render('builder/Edit', [
            'entry' => [
                'id' => $entry->id,
                'type' => $contentType->key,
                'type_label' => $contentType->singular,
                'title' => $entry->title,
                'path' => $entry->path,
                'status' => $entry->status->value,
                'locale' => $entry->locale,
            ],
            // Before the search address of the language: "/en/kereses".
            'prefix' => app(PublicUrls::class)->prefix(),
            // The languages a display condition can name (M12.3).
            'siteLocales' => app(Locales::class)->options(),
            'languages' => $locales->drawing(fn (): string => app(LanguageMarkup::class)->render($entry)),
            // The way to the page the canvas shows; a sample where it shows none (a header on its own).
            'breadcrumbs' => $locales->drawing(fn (): string => $shown === null ? app(BreadcrumbMarkup::class)->sample() : app(BreadcrumbMarkup::class)->render($shown)),
            // On the canvas an empty list says where the profiles are set.
            'social' => ($social = $locales->drawing(fn (): string => app(SocialMarkup::class)->render())) !== '' ? $social : '<p class="b-social-empty">'.e(__('core.social.empty')).'</p>',
            'share' => ShareTarget::of(app(PublicUrls::class)->entry($entry), $entry->title),
            'blocks' => $blocks,
            'media' => (object) $this->media->forIds([
                ...BlockTree::mediaIds([...$blocks, ...($autosaved ?? []), ...$frameBlocks, ...array_merge([], ...array_values($embedded))]),
                ...self::boundMedia($sample['data']),
                ...self::listMedia($queryResults),
            ]),
            'autosave' => $autosaved === null || $autosave === null ? null : [
                'saved_at' => $autosave->created_at->toIso8601String(),
                'user' => $autosave->user?->name,
                'blocks' => $autosaved,
            ],
            'lockedBy' => $this->lock->acquire($entry, $user)?->name,
            'sections' => (object) $embedded,
            'template' => $template === null ? null : [...$template, 'sampleId' => $sample['id'], 'data' => (object) $sample['data']],
            // The lists of the page, run once here; the canvas asks again when they change.
            'queries' => (object) $queryResults,
            'queryTypes' => $asDeveloper ? $this->queryTypes() : [],
            'shownEntry' => $shown?->id,
            // Which page it is, for the logo of a page (Logos).
            'page' => ShownPage::of($shown, $shown->type ?? '')->toArray(),
            // The pictures of the galleries that show a folder, and the folders to choose from (never a protected one).
            'sets' => (object) ($sets = $this->media->sets([...$blocks, ...($autosaved ?? []), ...$frameBlocks])),
            'setMedia' => (object) $this->media->forIds(array_values(array_unique(array_merge([], ...array_values($sets))))),
            'drawings' => (object) $this->media->drawings([...$blocks, ...($autosaved ?? []), ...$frameBlocks, ...array_merge([], ...array_values($embedded))]),
            'mediaFolders' => $asDeveloper ? array_values(array_map(fn (array $folder): array => ['id' => $folder['id'], 'name' => $folder['name'], 'depth' => $folder['depth'], 'count' => $folder['count']], array_filter(app(FolderService::class)->tree(), fn (array $folder): bool => ! $folder['locked']))) : [],
            'typeSources' => $asDeveloper ? (object) $this->typeSources() : (object) [],
            // Every menu, drawn for this page's address: the menu element only puts it in place.
            'menus' => $locales->drawing(fn (): array => $this->menus($entry)),
            // What the modules let pages embed (a form), drawn by them.
            'embeds' => (object) $locales->drawing(fn (): array => app(EmbedMarkup::class)->all()),
            'frames' => (object) $frameTrees,
            // A client sees the content tab and the templates allowed for clients, nothing else.
            'asDeveloper' => $asDeveloper,
            // The settings of the page itself (D-166); a section or a header has none.
            'settings' => $this->settings($contentType, $entry, $user),
            'conditionOptions' => $asDeveloper ? app(ConditionOptions::class)->all() : null,
            // The "Pages" menu of the top bar: another page opens in the builder.
            'pages' => Entry::query()->where('type', 'page')->whereNot('status', EntryStatus::Trash)->orderBy('title')->limit(500)
                ->get(['id', 'title', 'path', 'status'])
                ->map(fn (Entry $page): array => ['id' => $page->id, 'title' => $page->title, 'path' => app(PublicUrls::class)->entry($page), 'published' => $page->status === EntryStatus::Published])
                ->values(),
            'globalSections' => $asDeveloper ? $this->entriesOf(BuilderSections::GLOBAL, $entry) : [],
            'templates' => ($asDeveloper ? Entry::query()->where('type', BuilderSections::TEMPLATE)->whereNot('status', EntryStatus::Trash)->orderBy('title')->get() : $this->clientTemplates())
                ->map(fn (Entry $template): array => ['id' => $template->id, 'title' => $template->title, 'blocks' => $template->blocks ?? [], 'client' => ($template->fields['client'] ?? false) === true])
                ->values(),
            'siteElements' => array_values(array_map(fn (ElementDefinition $element): array => $element->toBuilder(), $this->elements->site())),
            'siteProblems' => $asDeveloper ? $this->elements->problems() : [],
            'design' => $design->get(),
            'classes' => $classes->all(),
            'designMedia' => (object) $design->fontMedia(),
        ]);
    }

    /** The classes edited in the builder are saved with the page: the page needs them. */
    public function update(Request $request, ContentType $contentType, Entry $entry, BlockValidator $validator, StyleClasses $classes): JsonResponse
    {
        $this->authorize($contentType, $entry);
        $user = $this->user($request);
        $this->ensureNotLocked($entry, $user);
        $seo = $contentType->public && $request->has('seo') ? SeoData::clean($request->validate(SeoData::rules())['seo'] ?? [], $entry->seo, $user->hasCapability('developer.fields')) : null;
        $page = $this->pageSettings($request, $contentType, $entry, $user);

        DB::transaction(function () use ($request, $classes, $validator, $entry, $user, $seo, $page): void {
            // Styles are the developer's: a client's classes are not even looked at.
            if ($user->hasCapability('developer.builder')) {
                $classes->save((array) $request->input('classes', []));
            }

            $this->entries->saveBlocks($entry, $this->tree($request, $validator, $entry, $user), $user, $seo, $page);
        });

        return response()->json(['saved_at' => $entry->updated_at->toIso8601String()]);
    }

    /**
     * What the page settings panel edits: a public page with its SEO, a
     * template only its look. Null: nothing to set (a header, a section).
     *
     * @return array<string, mixed>|null
     */
    private function settings(ContentType $type, Entry $entry, User $user): ?array
    {
        $isTemplate = in_array($type->key, [BuilderSections::TYPE_TEMPLATE, BuilderSections::MODULE_TEMPLATE], true);

        if (! $type->public && ! $isTemplate) {
            return null;
        }

        return [
            'isTemplate' => $isTemplate,
            'page' => (object) ($entry->page ?? []),
            'seo' => SeoData::form($entry->seo),
            'media' => (object) app(MediaLibrary::class)->summaries(array_filter([is_string($entry->seo['image'] ?? null) ? $entry->seo['image'] : ''])),
            'path' => $type->public ? app(PublicUrls::class)->entry($entry) : null,
            'site' => ['name' => app(Settings::class)->string('site.name'), 'url' => rtrim(config()->string('app.url'), '/')],
            'canCanonical' => $user->hasCapability('developer.fields'),
            // No code of others runs on a module's own pages: their address may be a secret.
            'canCode' => $user->hasCapability('developer.code') && $type->key !== BuilderSections::MODULE_TEMPLATE,
        ];
    }

    /**
     * The page settings sent, or null to keep them: they are the
     * developer's, and the code in them needs its own right.
     *
     * @return array<string, mixed>|null
     */
    private function pageSettings(Request $request, ContentType $type, Entry $entry, User $user): ?array
    {
        if (! $request->has('page') || ! $user->hasCapability('developer.builder') || $this->settings($type, $entry, $user) === null) {
            return null;
        }

        $page = PageSettings::clean($request->input('page'));

        if (! $user->hasCapability('developer.code')) {
            unset($page['code']);
            $page += array_intersect_key($entry->page ?? [], ['code' => true]);
        }

        return $type->public ? $page : array_diff_key($page, ['conditions' => true, 'otherwise' => true]);
    }

    public function autosave(Request $request, ContentType $contentType, Entry $entry, BlockValidator $validator): JsonResponse
    {
        $this->authorize($contentType, $entry);
        $user = $this->user($request);
        $this->ensureNotLocked($entry, $user);

        $revision = $this->revisions->autosaveBlocks($entry, $this->tree($request, $validator, $entry, $user), $user);

        return response()->json(['saved_at' => $revision->created_at->toIso8601String()]);
    }

    /**
     * The selected element as a new global section or section template.
     * A global section replaces the element on the page (the browser does that).
     */
    public function storeSection(Request $request, BlockValidator $validator, SchemaRepository $schema, BuilderSections $sections): JsonResponse
    {
        $input = $request->validate([
            'kind' => ['required', Rule::in([BuilderSections::GLOBAL, BuilderSections::TEMPLATE])],
            'title' => ['required', 'string', 'max:200'],
            'node' => ['required', 'array'],
        ]);
        $type = $schema->get()->type($input['kind']);
        abort_if($type === null, 404);
        $user = $this->user($request);
        $blocks = $validator->validate([$input['node']]);

        $entry = DB::transaction(function () use ($type, $input, $user, $blocks): Entry {
            $entry = $this->entries->create($type, $input['title'], $user);
            $this->entries->saveBlocks($entry, $blocks, $user);

            return $entry;
        });

        return response()->json(['id' => $entry->id, 'title' => $entry->title, 'blocks' => $blocks, 'sections' => (object) $sections->treesFor($blocks)]);
    }

    /**
     * Opens the template of a module's page (the cart) in the builder; the
     * first time it is made, with the page's element in a section.
     */
    public function modulePage(Request $request, string $kind, string $id, BlockValidator $validator, SchemaRepository $schema, BuilderSections $sections, Embeds $embeds): RedirectResponse
    {
        $option = collect($embeds->source($kind)?->options() ?? [])->firstWhere('id', $id);
        $type = $schema->get()->type(BuilderSections::MODULE_TEMPLATE);
        abort_if($option === null || $type === null, 404);

        $entry = $sections->moduleTemplateFor("{$kind}:{$id}", publishedOnly: false);

        if ($entry === null) {
            $user = $this->user($request);
            $element = collect($this->elements->all())->first(fn ($definition): bool => collect($definition->settings)->contains(fn (array $setting): bool => $setting['type'] === 'embed' && ($setting['source'] ?? '') === $kind));
            abort_if($element === null, 404);
            $key = collect($element->settings)->first(fn (array $setting): bool => $setting['type'] === 'embed')['key'];
            $blocks = $validator->validate([['id' => strtolower(Str::random(8)), 'type' => 'section', 'settings' => [], 'style' => [], 'children' => [
                ['id' => strtolower(Str::random(8)), 'type' => $element->type, 'settings' => [$key => $id], 'style' => []],
            ]]]);

            $entry = DB::transaction(function () use ($type, $option, $user, $blocks): Entry {
                $entry = $this->entries->create($type, (string) $option['name'], $user);
                $this->entries->saveBlocks($entry, $blocks, $user);

                return $entry;
            });
        }

        return redirect()->route('builder.edit', [BuilderSections::MODULE_TEMPLATE, $entry->id]);
    }

    /** The picture of a YouTube or Vimeo video, into the media library (the video element's poster). */
    public function videoPoster(Request $request, VideoPoster $posters): JsonResponse
    {
        $input = $request->validate(['source' => ['required', Rule::in(['youtube', 'vimeo'])], 'url' => ['required', 'string', 'max:500']]);
        $user = $this->user($request);
        abort_unless($user->can('media.upload'), 403);
        $id = $posters->fetch($input['source'], $input['url'], $user);

        if ($id === null) {
            throw ValidationException::withMessages(['url' => __('builder.errors.no_poster')]);
        }

        return response()->json(['id' => $id, 'media' => (object) $this->media->forIds([$id])]);
    }

    /** The lists of the canvas again, after their settings changed. */
    public function queries(Request $request, TemplatePreview $preview, QueryRunner $runner): JsonResponse
    {
        /** @var list<array<string, mixed>> $blocks */
        $blocks = array_values(array_filter((array) $request->input('blocks', []), is_array(...)));
        app(Locales::class)->use($request->string('locale')->toString());
        $template = $request->string('template')->toString();
        $entry = $template === '' ? null : Entry::query()->where('type', BuilderSections::TYPE_TEMPLATE)->find($template);
        $shownId = $request->string('entry')->toString();
        // The entry the canvas shows, for the related lists; only what a visitor could see comes back.
        $shown = $shownId === '' ? null : Entry::query()->whereNot('status', EntryStatus::Trash)->find($shownId);
        app(YoutubeLists::class)->prepare(StyleCompiler::flatten($blocks));
        $results = app(Locales::class)->drawing(fn (): array => $runner->run($blocks, $entry === null ? null : ($preview->archive($entry)['list'] ?? null), $shown));

        $sets = $this->media->sets($blocks);

        return response()->json([
            'queries' => (object) $results,
            'sets' => (object) $sets,
            'drawings' => (object) $this->media->drawings($blocks),
            'media' => (object) $this->media->forIds([...self::listMedia($results), ...array_merge([], ...array_values($sets))]),
        ]);
    }

    /**
     * Files the entries of the lists show through their fields.
     *
     * @param  array<string, array{items: list<array<string, array{kind: string, value: string}>>}>  $results
     * @return list<string>
     */
    private static function listMedia(array $results): array
    {
        $ids = [];

        foreach ($results as $result) {
            foreach ($result['items'] as $item) {
                array_push($ids, ...self::boundMedia($item));
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return list<array{key: string, label: string, fields: list<array{key: string, label: string, type: string}>}> the types a list element can list, with the fields a list can filter and order by */
    private function queryTypes(): array
    {
        $types = array_filter(app(SchemaRepository::class)->get()->types, fn (ContentType $type): bool => $type->public && $type->access === null);

        return array_values(array_map(fn (ContentType $type): array => [
            'key' => $type->key,
            'label' => $type->plural,
            'fields' => array_map(
                fn (string $key, FieldDefinition $field): array => ['key' => $key, 'label' => (string) $field->label, 'type' => $field->type],
                array_keys($type->indexedFields()),
                array_values($type->indexedFields()),
            ),
        ], $types));
    }

    /** @return array<string, list<array{key: string, label: string, kind: string}>> what an entry of each type can show, for the bindings inside a list */
    private function typeSources(): array
    {
        $data = app(DynamicData::class);
        $sources = [];

        foreach (app(SchemaRepository::class)->get()->types as $type) {
            if ($type->public && $type->access === null) {
                $sources[$type->key] = $data->sources($type, whole: false);
            }
        }

        return $sources;
    }

    /** Another entry as the sample of a content type's template. */
    public function sample(Request $request, string $template, TemplatePreview $preview, BuilderSections $sections): JsonResponse
    {
        $entry = Entry::query()->where('type', BuilderSections::TYPE_TEMPLATE)->findOrFail($template);
        abort_if($preview->typeOf($entry) === null, 404);
        $sample = app(Locales::class)->drawing(fn (): array => $preview->sample($entry, $request->string('entry')->toString() ?: null));
        $trees = $sections->treesFor($sample['content']);
        $media = $this->media->forIds(BlockTree::mediaIds([...$sample['content'], ...array_merge([], ...array_values($trees))]));

        $media += $this->media->forIds(self::boundMedia($sample['data']));

        return response()->json([
            'id' => $sample['id'],
            'data' => (object) $sample['data'],
            'sections' => (object) [...$trees, BuilderSections::CONTENT => $sample['content']],
            'media' => (object) $media,
        ]);
    }

    /**
     * Files the entry shows through its fields (a bound image).
     *
     * @param  array<string, array{kind: string, value: string}>  $data
     * @return list<string>
     */
    private static function boundMedia(array $data): array
    {
        return array_values(array_unique(DynamicData::mediaIds($data)));
    }

    /** The tree of a global section picked in the builder, with what it shows. */
    public function showSection(Request $request, BuilderSections $sections): JsonResponse
    {
        $id = $request->string('id')->toString();
        $trees = $sections->treesFor([['id' => 'lookup', 'type' => 'global-section', 'settings' => ['section' => $id]]]);
        $blocks = array_merge([], ...array_values($trees));

        return response()->json(['sections' => (object) $trees, 'media' => (object) $this->media->forIds(BlockTree::mediaIds($blocks))]);
    }

    /** @return list<array{id: string, title: string}> */
    private function entriesOf(string $type, Entry $except): array
    {
        return array_values(Entry::query()->where('type', $type)->whereNot('status', EntryStatus::Trash)->whereKeyNot($except->id)->orderBy('title')
            ->get(['id', 'title'])
            ->map(fn (Entry $entry): array => ['id' => $entry->id, 'title' => $entry->title])
            ->all());
    }

    /** Address, sizes and alt text of files picked in the builder. */
    public function media(Request $request): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['ulid']]);

        return response()->json((object) $this->media->forIds(array_values(array_filter($request->array('ids'), is_string(...)))));
    }

    private function ensureNotLocked(Entry $entry, User $user): void
    {
        $other = $this->lock->heldByOther($entry, $user);
        abort_if($other !== null, 423, __('content.errors.locked', ['name' => $other->name ?? '']));
    }

    /**
     * The tree to store: as sent for a developer, with only the allowed
     * changes for a client (ClientTree).
     *
     * @return list<array<string, mixed>>
     */
    private function tree(Request $request, BlockValidator $validator, Entry $entry, User $user): array
    {
        $tree = $validator->validate($request->input('blocks'));

        if ($user->hasCapability('developer.builder')) {
            return $tree;
        }

        /** @var list<array<string, mixed>> $stored */
        $stored = $entry->blocks ?? [];

        /** @var list<array<string, mixed>> $allowed */
        $allowed = $this->clientTemplates()->flatMap(fn (Entry $template): array => $template->blocks ?? [])->values()->all();

        return app(ClientTree::class)->merge($stored, $tree, $allowed);
    }

    /** @return Collection<int, Entry> section templates a client may insert */
    private function clientTemplates(): Collection
    {
        return Entry::query()->where('type', BuilderSections::TEMPLATE)->whereNot('status', EntryStatus::Trash)->orderBy('title')->get()
            ->filter(fn (Entry $template): bool => ($template->fields['client'] ?? false) === true)->values();
    }

    private function authorize(ContentType $contentType, Entry $entry): void
    {
        abort_unless($contentType->supports('builder'), 404);
        Gate::authorize('update', $entry);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** @return list<array{id: string, name: string, html: string}> */
    private function menus(Entry $entry): array
    {
        $markup = app(MenuMarkup::class)->all((string) app(PublicUrls::class)->entry($entry));

        return array_values(Menu::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Menu $menu): array => ['id' => $menu->id, 'name' => $menu->name, 'html' => $markup[$menu->id] ?? ''])->all());
    }
}
