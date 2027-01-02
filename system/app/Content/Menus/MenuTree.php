<?php

declare(strict_types=1);

namespace App\Content\Menus;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\SchemaRepository;
use App\Core\System\Value;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * A menu as a visitor gets it: labels and addresses worked out, items whose
 * target cannot be seen (a draft, a switched-off type) and hidden ones left
 * out together with what is below them.
 */
final readonly class MenuTree
{
    private const string ENTRY = 'id,type,locale,translation_group,title,path,status';

    private const string TERM = 'id,taxonomy,locale,translation_group,name,slug';

    public function __construct(private SchemaRepository $schema, private Locales $locales, private PublicUrls $urls) {}

    /**
     * @return array{name: string, items: list<array{label: string, url: string|null, new_tab: bool, class: string, shown_on: string, panel: string|null, children: list<mixed>}>}|null
     */
    public function resolve(string $menuId): ?array
    {
        $menu = $this->drawn($menuId);

        if ($menu === null) {
            return null;
        }

        // Only what a link needs: the content of every page in the menu would be megabytes.
        $rows = MenuItem::query()->where('menu_id', $menu->id)->where('shown_on', '!=', 'none')->with(['entry:'.self::ENTRY, 'term:'.self::TERM, 'panel:id,status'])->orderBy('sort_order')->get();
        $this->translations($rows);
        $items = collect($rows->all())->groupBy(fn (MenuItem $item): string => (string) $item->parent_id);

        return ['name' => $menu->name, 'items' => $this->level($items, '')];
    }

    /** The menu in the language drawn, if it is translated (D-092). */
    private function drawn(string $menuId): ?Menu
    {
        $menu = Menu::query()->find($menuId);

        return $menu === null || $menu->locale === $this->locales->current()
            ? $menu
            : Menu::query()->where('translation_group', $menu->translation_group)->where('locale', $this->locales->current())->first() ?? $menu;
    }

    /** @return list<string> the sections that drop down under its items */
    public function panels(string $menuId): array
    {
        $menu = $this->drawn($menuId);

        return $menu === null ? [] : array_values(array_unique(Value::strings(MenuItem::query()->where('menu_id', $menu->id)->whereNull('parent_id')->whereNotNull('panel_id')->where('shown_on', '!=', 'none')->orderBy('sort_order')->pluck('panel_id')->all())));
    }

    /**
     * @param  Collection<array-key, Collection<int, MenuItem>>  $items  by parent id ('' for the top)
     * @return list<array{label: string, url: string|null, new_tab: bool, class: string, shown_on: string, panel: string|null, children: list<mixed>}>
     */
    private function level(Collection $items, string $parent): array
    {
        $nodes = [];

        foreach ($items->get($parent) ?? [] as $item) {
            $target = $this->target($item);

            if ($target === null) {
                continue;
            }

            $nodes[] = [
                'label' => $item->label ?? $target['label'],
                'url' => $target['url'],
                'new_tab' => $item->new_tab,
                'class' => Value::string($item->css_class),
                'shown_on' => $item->shown_on,
                // Only the first level has room for one.
                'panel' => $parent === '' && $item->panel !== null && $item->panel->status !== EntryStatus::Trash ? $item->panel->id : null,
                'children' => $this->level($items, $item->id),
            ];
        }

        return $nodes;
    }

    /**
     * The pages and terms in the language drawn, where they are translated
     * (D-092), all at once.
     *
     * @param  EloquentCollection<int, MenuItem>  $items
     */
    private function translations(EloquentCollection $items): void
    {
        $locale = $this->locales->current();
        $foreign = fn (string $relation): array => $items->map(fn (MenuItem $item): mixed => $item->getRelation($relation))->filter(fn (mixed $target): bool => ($target instanceof Entry || $target instanceof Term) && $target->locale !== $locale)->pluck('translation_group')->unique()->values()->all();
        $groups = ['entry' => $foreign('entry'), 'term' => $foreign('term')];

        $found = [
            'entry' => $groups['entry'] === [] ? collect() : Entry::query()->whereIn('translation_group', $groups['entry'])->where('locale', $locale)->where('status', EntryStatus::Published)->get(explode(',', self::ENTRY))->keyBy('translation_group'),
            'term' => $groups['term'] === [] ? collect() : Term::query()->whereIn('translation_group', $groups['term'])->where('locale', $locale)->get(explode(',', self::TERM))->keyBy('translation_group'),
        ];

        foreach ($items as $item) {
            foreach ($found as $relation => $translated) {
                $target = $item->getRelation($relation);

                if (($target instanceof Entry || $target instanceof Term) && $translated->has($target->translation_group)) {
                    $item->setRelation($relation, $translated->get($target->translation_group));
                }
            }
        }
    }

    /** @return array{label: string, url: string|null}|null */
    private function target(MenuItem $item): ?array
    {
        $schema = $this->schema->get();

        switch ($item->kind) {
            case 'entry':
                $entry = $item->entry;
                $type = $entry === null ? null : $schema->type($entry->type);
                $url = $entry === null ? null : $this->urls->entry($entry);

                if ($entry === null || $type === null || ! $type->public || $entry->status !== EntryStatus::Published || $url === null) {
                    return null;
                }

                return ['label' => $entry->title, 'url' => $url];
            case 'term':
                $term = $item->term;
                $taxonomy = $term === null ? null : $schema->taxonomy($term->taxonomy);

                return $term === null || $taxonomy === null || ! $taxonomy->public
                    ? null
                    : (($url = $this->urls->term($taxonomy, $term->slug, $term->locale)) === null ? null : ['label' => $term->name, 'url' => $url]);
            case 'archive':
                $type = $schema->type((string) $item->type_key);

                $url = $type === null || ! $type->public ? null : $this->urls->archive($type);

                return $type === null || $url === null ? null : ['label' => $type->plural, 'url' => $url];
            case 'url':
                return ['label' => (string) $item->label, 'url' => (string) $item->url];
            default:
                return ['label' => (string) $item->label, 'url' => null];
        }
    }
}
