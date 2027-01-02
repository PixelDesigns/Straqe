<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Elements\ElementRegistry;
use App\Builder\Rendering\BlockRenderer;
use App\Builder\Styles\StyleCompiler;
use App\Content\Fields\ReferenceField;
use App\Content\Locales;
use App\Content\Menus\MenuTree;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\System\Value;
use Illuminate\Support\Collection;

/**
 * Global sections, section templates, headers and footers: entries of the
 * builder (app/Builder/Definitions) that pages use, each in the language
 * drawn when it is translated (D-092).
 */
final readonly class BuilderSections
{
    /** What choosing needs: not the content of every header and template. */
    private const array LIGHT = ['id', 'type', 'locale', 'translation_group', 'status', 'fields', 'updated_at'];

    public const string GLOBAL = 'global_section';

    public const string TEMPLATE = 'section_template';

    public const string TYPE_TEMPLATE = 'type_template';

    /** The template of a module's page (the cart): the one that embeds it ("shop-page:cart"). */
    public const string MODULE_TEMPLATE = 'module_template';

    /** Popups of the whole site, with rules of their own (D-130): the content type of the Popups module. */
    public const string POPUP = 'popup';

    /** The key under which the entry's own tree is drawn by the template-content element. */
    public const string CONTENT = BlockRenderer::CONTENT;

    public function __construct(private ElementRegistry $elements, private Locales $locales, private SchemaRepository $schema, private MenuTree $menus) {}

    /**
     * The same section, header or template in the language drawn (D-092):
     * its translation if there is one, otherwise itself.
     */
    public function translated(Entry $entry, bool $publishedOnly = false): Entry
    {
        if ($entry->locale === $this->locales->current()) {
            return $entry;
        }

        return Entry::query()->where('translation_group', $entry->translation_group)->where('locale', $this->locales->current())
            ->when($publishedOnly, fn ($query) => $query->where('status', EntryStatus::Published), fn ($query) => $query->whereNot('status', EntryStatus::Trash))
            ->first() ?? $entry;
    }

    /**
     * One entry of each translation group, the site's own language first:
     * the rules (which type a header is for) are read from the original.
     *
     * @param  Collection<int, Entry>  $entries
     * @return Collection<int, Entry>
     */
    private function originals(Collection $entries): Collection
    {
        $default = $this->locales->default();
        $chosen = [];

        foreach ($entries->groupBy('translation_group') as $group) {
            $chosen[] = $group->first(fn (Entry $entry): bool => $entry->locale === $default) ?? $group->firstOrFail();
        }

        usort($chosen, fn (Entry $a, Entry $b): int => $b->updated_at <=> $a->updated_at);

        return collect($chosen);
    }

    /**
     * The trees of the global sections a tree shows, also those inside them.
     * Under "menu:…" the sections that drop down in a menu, each in an
     * element of its own, so both the drawing and the styles reach them.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return array<string, list<array<string, mixed>>>
     */
    public function treesFor(array $tree): array
    {
        $found = [];
        $wanted = $this->references($tree, $found);

        for ($depth = 0; $wanted !== [] && $depth < BlockRenderer::MAX_EMBEDDED; $depth++) {
            $entries = Entry::query()->where('type', self::GLOBAL)->whereNot('status', EntryStatus::Trash)->whereKey($wanted)->get(['id', 'locale', 'translation_group', 'blocks']);
            $wanted = [];

            foreach ($entries as $entry) {
                // Under the id the page points to, the content in the language drawn.
                /** @var list<array<string, mixed>> $blocks */
                $blocks = $this->translated($entry)->blocks ?? [];
                $found[$entry->id] = $blocks;
                $wanted = [...$wanted, ...$this->references($blocks, $found)];
            }

            $wanted = array_values(array_diff(array_unique($wanted), array_keys($found)));
        }

        return $found;
    }

    /**
     * Header or footer of a content type: one meant for it beats one for everywhere.
     *
     * @param  'header'|'footer'  $kind
     */
    public function frameFor(string $kind, string $typeKey, bool $publishedOnly): ?Entry
    {
        $candidates = $this->originals(Entry::query()
            ->where('type', $kind)
            ->when($publishedOnly, fn ($query) => $query->where('status', EntryStatus::Published), fn ($query) => $query->whereNot('status', EntryStatus::Trash))
            ->orderByDesc('updated_at')
            ->get(self::LIGHT));

        $conditions = fn (Entry $entry): array => array_values(array_filter((array) ($entry->fields['conditions'] ?? []), is_string(...)));
        $chosen = $candidates->first(fn (Entry $entry): bool => in_array($typeKey, $conditions($entry), true))
            ?? $candidates->first(fn (Entry $entry): bool => $conditions($entry) === []);

        return $this->whole($chosen, $publishedOnly);
    }

    /**
     * The layout of an entry: the template it picked itself (its template
     * column), otherwise the one of its content type, the latest changed
     * that is not only for picking.
     */
    public function templateFor(Entry $entry, bool $publishedOnly): ?Entry
    {
        $query = fn () => Entry::query()
            ->where('type', self::TYPE_TEMPLATE)
            ->when($publishedOnly, fn ($query) => $query->where('status', EntryStatus::Published), fn ($query) => $query->whereNot('status', EntryStatus::Trash));

        if (is_string($entry->template) && $entry->template !== '') {
            $own = $query()->whereKey($entry->template)->first();

            if ($own !== null) {
                return $this->translated($own, $publishedOnly);
            }
        }

        $chosen = $this->originals($query()->orderByDesc('updated_at')->get(self::LIGHT))
            ->first(fn (Entry $template): bool => self::isForEntriesOf($template, $entry->type) && ! self::isOnlyChosen($template));

        return $this->whole($chosen, $publishedOnly);
    }

    /**
     * The templates an entry of the type may pick, by name.
     *
     * @return list<Entry>
     */
    public function templatesFor(string $typeKey): array
    {
        return array_values($this->originals(Entry::query()
            ->where('type', self::TYPE_TEMPLATE)
            ->whereNot('status', EntryStatus::Trash)
            ->orderByDesc('updated_at')->get([...self::LIGHT, 'title']))
            ->filter(fn (Entry $template): bool => self::isForEntriesOf($template, $typeKey))
            ->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)->all());
    }

    /** For special pages: no entry gets it without picking it. */
    public static function isOnlyChosen(Entry $template): bool
    {
        return ($template->fields['only_chosen'] ?? false) === true;
    }

    private static function isForEntriesOf(Entry $template, string $typeKey): bool
    {
        return ($template->fields['for_type'] ?? null) === $typeKey && ($template->fields['kind'] ?? 'single') !== 'archive';
    }

    /**
     * The list template of an archive: a content type's key, or
     * "taxonomy:{key}" for the pages of a taxonomy's terms; the latest changed.
     */
    public function archiveTemplateFor(string $key, bool $publishedOnly): ?Entry
    {
        $chosen = $this->originals(Entry::query()
            ->where('type', self::TYPE_TEMPLATE)
            ->when($publishedOnly, fn ($query) => $query->where('status', EntryStatus::Published), fn ($query) => $query->whereNot('status', EntryStatus::Trash))
            ->orderByDesc('updated_at')->get(self::LIGHT))
            ->first(fn (Entry $template): bool => ($template->fields['for_type'] ?? null) === $key && ($template->fields['kind'] ?? 'single') === 'archive');

        return $this->whole($chosen, $publishedOnly);
    }

    /**
     * The template of a module's page: the latest changed one whose tree
     * embeds it ("shop-page:cart"), in the language drawn.
     */
    public function moduleTemplateFor(string $embed, bool $publishedOnly): ?Entry
    {
        [$kind, $id] = [...explode(':', $embed, 2), ''];
        $chosen = $this->originals(Entry::query()
            ->where('type', self::MODULE_TEMPLATE)
            ->when($publishedOnly, fn ($query) => $query->where('status', EntryStatus::Published), fn ($query) => $query->whereNot('status', EntryStatus::Trash))
            ->orderByDesc('updated_at')->get([...self::LIGHT, 'blocks']))
            ->first(fn (Entry $template): bool => $this->embeds(is_array($template->blocks) ? $template->blocks : [], $kind, $id));

        return $this->whole($chosen, $publishedOnly);
    }

    /**
     * The popups of a page of the type, each as a popup element around its
     * content: so the element's markup, style and script serve both. The
     * rules (where, when, how often) are the fields of the original, the
     * content and the name come in the language drawn.
     *
     * @param  callable(string): string  $siteTime  a stored moment in the site's own time
     * @return list<array<string, mixed>>
     */
    public function popupsFor(string $typeKey, bool $publishedOnly, callable $siteTime, ?Entry $shown = null): array
    {
        // The Popups module is off: what was made stays, but nothing shows.
        if ($this->schema->get()->type(self::POPUP) === null) {
            return [];
        }

        $nodes = [];
        $originals = $this->originals(Entry::query()
            ->where('type', self::POPUP)
            ->when($publishedOnly, fn ($query) => $query->where('status', EntryStatus::Published), fn ($query) => $query->whereNot('status', EntryStatus::Trash))
            ->orderByDesc('updated_at')->get(self::LIGHT));

        foreach ($originals->sortBy('id') as $original) {
            $where = array_values(array_filter((array) ($original->fields['conditions'] ?? []), is_string(...)));
            $pages = ReferenceField::ids($original->fields['pages'] ?? null);
            // No rule: everywhere. Otherwise the type of the page or the page itself has to be named.
            $fits = ($where === [] && $pages === []) || in_array($typeKey, $where, true) || ($shown !== null && $this->isAmong($shown, $pages));
            $entry = $fits ? $this->whole($original, $publishedOnly) : null;

            if ($entry === null || ! is_array($entry->blocks) || $entry->blocks === []) {
                continue;
            }

            $rules = $original->fields;
            $moment = fn (string $key): string => is_string($rules[$key] ?? null) && $rules[$key] !== '' ? $siteTime($rules[$key]) : '';
            $settings = ['label' => $entry->title, 'handle' => $entry->slug];

            foreach (['delay', 'scroll', 'frequency', 'position', 'device'] as $key) {
                if (is_string($rules[$key] ?? null)) {
                    $settings[$key] = $rules[$key];
                }
            }

            // Never the element's own button: this one belongs to no place on the page.
            $settings['trigger'] = in_array($rules['trigger'] ?? null, ['scroll', 'exit', 'link'], true) ? $rules['trigger'] : 'delay';

            $nodes[] = [
                'id' => 'p'.substr(hash('xxh3', $original->id), 0, 9),
                'type' => 'popup',
                'settings' => $settings,
                'style' => [],
                'conditions' => [['kind' => 'date', 'from' => $moment('from'), 'to' => $moment('until')]],
                'children' => $entry->blocks,
            ];
        }

        return $nodes;
    }

    /**
     * Whether the entry shown is one of those picked, or a translation of one.
     *
     * @param  list<string>  $ids
     */
    private function isAmong(Entry $shown, array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        return in_array($shown->id, $ids, true)
            || Entry::query()->whereKey($ids)->where('translation_group', $shown->translation_group)->exists();
    }

    /** @param list<mixed> $tree */
    public function embeds(array $tree, string $kind, string $id): bool
    {
        foreach (StyleCompiler::flatten(Value::rows($tree)) as $node) {
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            foreach ($this->elements->find(Value::string($node['type'] ?? ''))->settings ?? [] as $setting) {
                if ($setting['type'] === 'embed' && ($setting['source'] ?? '') === $kind && ($settings[$setting['key']] ?? $setting['default'] ?? null) === $id) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The chosen one with its content, in the language drawn. */
    private function whole(?Entry $chosen, bool $publishedOnly): ?Entry
    {
        $entry = $chosen?->fresh();

        return $entry === null ? null : $this->translated($entry, $publishedOnly);
    }

    /**
     * @param  list<array<string, mixed>>  $tree
     * @param  array<string, list<array<string, mixed>>>  $found  gets what drops down in the menus of the tree
     * @return list<string>
     */
    private function references(array $tree, array &$found): array
    {
        $ids = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            $menu = ($node['type'] ?? null) === 'menu' && is_array($node['settings'] ?? null) ? ($node['settings']['menu'] ?? null) : null;

            if (is_string($menu) && ! isset($found["menu:{$menu}"])) {
                $panels = $this->menus->panels($menu);
                array_push($ids, ...$panels);

                if ($panels !== []) {
                    $found["menu:{$menu}"] = array_map(fn (int $index, string $id): array => ['id' => "panel{$index}", 'type' => 'global-section', 'settings' => ['section' => $id]], array_keys($panels), $panels);
                }
            }

            $embeds = $this->elements->find(Value::string($node['type'] ?? ''))?->embeds;
            $value = $embeds === null || $embeds === self::CONTENT || ! is_array($node['settings'] ?? null) ? null : ($node['settings'][$embeds] ?? null);

            if (is_string($value)) {
                $ids[] = $value;
            }
        }

        return $ids;
    }
}
