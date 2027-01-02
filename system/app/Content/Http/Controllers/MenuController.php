<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Locales;
use App\Content\Menus\Menu;
use App\Content\Menus\MenuItem;
use App\Content\Menus\MenuPanels;
use App\Content\Menus\MenuService;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Website → Menus (MENUS-FORMS.md 3.). Access: the "can" middleware of the routes. */
final readonly class MenuController
{
    public function __construct(private MenuService $menus) {}

    public function index(Request $request, SchemaRepository $schema, Locales $locales, MenuPanels $panels): Response
    {
        $all = Menu::query()->orderBy('name')->get(['id', 'name', 'locale', 'translation_group']);
        $current = $request->filled('menu') ? $all->firstWhere('id', $request->string('menu')->toString()) : $all->first();
        $types = array_filter($schema->get()->types, fn (ContentType $type): bool => $type->public && $type->access === null);

        return Inertia::render('site/Menus', [
            'menus' => $all->map(fn (Menu $menu): array => ['id' => $menu->id, 'name' => $menu->name, 'locale' => $menu->locale])->values(),
            'menu' => $current === null ? null : [
                'id' => $current->id,
                'name' => $current->name,
                'locale' => $current->locale,
                'items' => $this->tree($current),
                // The other languages of the menu (MULTILINGUAL.md 5.).
                'translations' => (object) $all->where('translation_group', $current->translation_group)->where('id', '!=', $current->id)
                    ->mapWithKeys(fn (Menu $menu): array => [$menu->locale => $menu->id])->all(),
            ],
            // The sections that can drop down under an item; none without the builder.
            'panels' => $panels->all(),
            'languages' => $locales->isMultilingual() ? $locales->options() : [],
            'types' => array_values(array_map(fn (ContentType $type): array => ['key' => $type->key, 'label' => $type->plural, 'archive' => $type->urlPrefix !== ''], $types)),
            'terms' => Term::query()->whereIn('taxonomy', array_keys(array_filter($schema->get()->taxonomies, fn ($taxonomy): bool => $taxonomy->public)))
                ->orderBy('taxonomy')->orderBy('name')->limit(500)->get(['id', 'name', 'taxonomy'])
                ->map(fn (Term $term): array => ['id' => $term->id, 'name' => $term->name, 'taxonomy' => $schema->get()->taxonomy($term->taxonomy)->plural ?? $term->taxonomy])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:100']]);
        $menu = $this->menus->create($request->string('name')->trim()->toString(), $this->user($request), $request->string('locale')->toString() ?: null);

        return to_route('menus.index', ['menu' => $menu->id]);
    }

    public function update(Request $request, Menu $menu): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:100'], 'items' => ['array']]);
        $this->menus->rename($menu, $request->string('name')->trim()->toString(), $this->user($request));
        $this->menus->save($menu, (array) $request->input('items', []), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('content.menus.saved')]);

        return back();
    }

    /** "Fordítás készítése": a copy in the other language, or the one there is. */
    public function translate(Request $request, Menu $menu, Locales $locales): RedirectResponse
    {
        $request->validate(['locale' => ['required', 'string', 'in:'.implode(',', array_diff($locales->all(), [$menu->locale]))]]);
        $translation = $this->menus->translate($menu, $request->string('locale')->toString(), $this->user($request));

        return to_route('menus.index', ['menu' => $translation->id]);
    }

    /** "Menübe" in the editor (M11.2): the entry at the end of the menu or under an item of it. */
    public function addEntry(Request $request, Menu $menu): RedirectResponse
    {
        /** @var array{entry_id: string, parent_id?: string|null} $valid */
        $valid = $request->validate([
            'entry_id' => ['required', 'string', 'exists:entries,id'],
            'parent_id' => ['nullable', 'string'],
        ]);
        $entry = Entry::query()->findOrFail($valid['entry_id']);
        $this->menus->append($menu, $entry, $valid['parent_id'] ?? null, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('content.menus.added', ['menu' => $menu->name])]);

        return back();
    }

    public function destroy(Request $request, Menu $menu): RedirectResponse
    {
        $this->menus->delete($menu, $this->user($request));

        return to_route('menus.index');
    }

    /** @return list<array<string, mixed>> the items for the editor, with what they point to */
    private function tree(Menu $menu): array
    {
        $items = MenuItem::query()->where('menu_id', $menu->id)->with(['entry:id,title,type', 'term:id,name'])->orderBy('sort_order')->get();
        $byParent = $items->groupBy(fn (MenuItem $item): string => (string) $item->parent_id);
        $level = /** @return list<array<string, mixed>> */ function (string $parent) use (&$level, $byParent): array {
            /** @var Closure(string): list<array<string, mixed>> $level */
            return array_map(fn (MenuItem $item): array => [
                'id' => $item->id,
                'kind' => $item->kind,
                'entry_id' => $item->entry_id,
                'term_id' => $item->term_id,
                'type_key' => $item->type_key,
                'url' => $item->url,
                'label' => $item->label,
                'new_tab' => $item->new_tab,
                'css_class' => $item->css_class,
                'shown_on' => $item->shown_on,
                'panel_id' => $item->panel_id,
                // What the label falls back to, and whether the target is gone.
                'target' => $item->entry !== null ? $item->entry->title : $item->term?->name,
                'missing' => ($item->kind === 'entry' && $item->entry === null) || ($item->kind === 'term' && $item->term === null),
                'children' => $level($item->id),
            ], array_values($byParent->get($parent)?->all() ?? []));
        };

        return $level('');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
