<?php

declare(strict_types=1);

namespace App\Content\Menus;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only one that changes menus: a whole tree is saved at once, checked
 * (at most three levels, 300 items, each kind with its target).
 */
final readonly class MenuService
{
    public const int MAX_DEPTH = 3;

    public const int MAX_ITEMS = 300;

    public function __construct(private ActivityLogger $log, private Locales $locales, private MenuPanels $panels) {}

    public function create(string $name, User $user, ?string $locale = null): Menu
    {
        $menu = Menu::query()->create([
            'name' => $name,
            'locale' => $locale !== null && $this->locales->has($locale) ? $locale : $this->locales->default(),
            'translation_group' => strtolower((string) Str::ulid()),
        ]);
        $this->log->log('menu.created', $menu, ['name' => $name], $user);

        return $menu;
    }

    /**
     * The menu in another language (D-092): a copy whose pages and terms point
     * to their translations where there are any. An existing one is returned.
     */
    public function translate(Menu $source, string $locale, User $user): Menu
    {
        $existing = Menu::query()->where('translation_group', $source->translation_group)->where('locale', $locale)->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($source, $locale, $user): Menu {
            $menu = Menu::query()->create(['name' => $source->name, 'locale' => $locale, 'translation_group' => $source->translation_group]);
            $ids = [];

            foreach (MenuItem::query()->where('menu_id', $source->id)->orderBy('parent_id')->orderBy('sort_order')->get() as $item) {
                $ids[$item->id] = strtolower((string) Str::ulid());
            }

            foreach (MenuItem::query()->where('menu_id', $source->id)->get() as $item) {
                MenuItem::query()->forceCreate([
                    ...$item->only(['sort_order', 'kind', 'type_key', 'url', 'label', 'new_tab', 'css_class', 'shown_on', 'panel_id']),
                    'id' => $ids[$item->id],
                    'menu_id' => $menu->id,
                    'parent_id' => $item->parent_id === null ? null : ($ids[$item->parent_id] ?? null),
                    'entry_id' => $item->entry_id === null ? null : self::translationOf('entries', $item->entry_id, $locale),
                    'term_id' => $item->term_id === null ? null : self::translationOf('terms', $item->term_id, $locale),
                ]);
            }

            $this->log->log('menu.translated', $menu, ['name' => $menu->name, 'locale' => $locale], $user);

            return $menu;
        });
    }

    /** The id of the same entry or term in another language, or the original when it is not translated. */
    private static function translationOf(string $table, string $id, string $locale): string
    {
        $group = DB::table($table)->where('id', $id)->value('translation_group');
        $translated = $group === null ? null : DB::table($table)->where('translation_group', $group)->where('locale', $locale)->value('id');

        return is_string($translated) ? $translated : $id;
    }

    public function rename(Menu $menu, string $name, User $user): void
    {
        $menu->update(['name' => $name]);
        $this->log->log('menu.updated', $menu, ['name' => $name], $user);
    }

    public function delete(Menu $menu, User $user): void
    {
        $menu->delete();
        $this->log->log('menu.deleted', null, ['name' => $menu->name], $user);
    }

    /**
     * The entry as a new item at the end of the menu, or under an item of it
     * (from the editor, M11.2): the other items stay as they are.
     *
     * @throws ValidationException
     */
    public function append(Menu $menu, Entry $entry, ?string $parentId, User $user): MenuItem
    {
        $parent = $parentId === null ? null : $menu->items()->find($parentId);

        if ($parentId !== null && $parent === null) {
            throw ValidationException::withMessages(['parent_id' => __('content.menus.invalid_item', ['label' => '?'])]);
        }

        $depth = 1;

        for ($item = $parent; $item !== null; $item = $item->parent_id === null ? null : $menu->items()->find($item->parent_id)) {
            $depth++;
        }

        if ($depth > self::MAX_DEPTH) {
            throw ValidationException::withMessages(['parent_id' => __('content.menus.too_deep', ['max' => self::MAX_DEPTH])]);
        }

        if ($menu->items()->count() >= self::MAX_ITEMS) {
            throw ValidationException::withMessages(['menu_id' => __('content.menus.too_many', ['max' => self::MAX_ITEMS])]);
        }

        return DB::transaction(function () use ($menu, $entry, $parent, $user): MenuItem {
            $item = MenuItem::query()->forceCreate([
                'id' => strtolower((string) Str::ulid()),
                'menu_id' => $menu->id,
                'parent_id' => $parent?->id,
                'sort_order' => Value::int($menu->items()->where('parent_id', $parent?->id)->max('sort_order')) + 1,
                'kind' => 'entry',
                'entry_id' => $entry->id,
                'new_tab' => false,
            ]);
            $menu->touch();
            $this->log->log('menu.updated', $menu, ['name' => $menu->name], $user);

            return $item;
        });
    }

    /**
     * Replaces the items of the menu with the given tree.
     *
     * @param  array<mixed>  $tree  list of {kind, entry_id?, term_id?, type_key?, url?, label?, new_tab?, css_class?, shown_on?, panel_id?, children?}
     *
     * @throws ValidationException
     */
    public function save(Menu $menu, array $tree, User $user): void
    {
        $rows = [];
        $this->flatten($tree, null, 1, $rows);
        // A section deleted meanwhile, or never one, is left out.
        $panels = array_filter(array_column($rows, 'panel_id')) === [] ? [] : $this->panels->ids();
        $rows = array_map(fn (array $row): array => [...$row, 'panel_id' => in_array($row['panel_id'], $panels, true) ? $row['panel_id'] : null], $rows);

        if (count($rows) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => __('content.menus.too_many', ['max' => self::MAX_ITEMS])]);
        }

        DB::transaction(function () use ($menu, $rows, $user): void {
            $menu->items()->delete();

            foreach ($rows as $row) {
                MenuItem::query()->forceCreate([...$row, 'menu_id' => $menu->id]);
            }

            $menu->touch();
            $this->log->log('menu.updated', $menu, ['name' => $menu->name], $user);
        });
    }

    /**
     * @param  array<mixed>  $nodes
     * @param  list<array<string, mixed>>  $rows
     *
     * @throws ValidationException
     */
    private function flatten(array $nodes, ?string $parent, int $depth, array &$rows): void
    {
        // Nothing under an item of the last level is not a level too many.
        if ($nodes !== [] && $depth > self::MAX_DEPTH) {
            throw ValidationException::withMessages(['items' => __('content.menus.too_deep', ['max' => self::MAX_DEPTH])]);
        }

        foreach (array_values($nodes) as $order => $node) {
            if (! is_array($node)) {
                continue;
            }

            $id = strtolower((string) Str::ulid());
            $row = $this->row($node);
            $rows[] = ['id' => $id, 'parent_id' => $parent, 'sort_order' => $order, ...$row];
            $this->flatten(is_array($node['children'] ?? null) ? $node['children'] : [], $id, $depth + 1, $rows);
        }
    }

    /**
     * @param  array<mixed>  $node
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function row(array $node): array
    {
        $kind = $node['kind'] ?? null;
        $label = is_string($node['label'] ?? null) ? mb_substr(trim($node['label']), 0, 200) : '';
        $string = fn (string $key, int $max): ?string => is_string($node[$key] ?? null) && trim($node[$key]) !== '' ? mb_substr(trim($node[$key]), 0, $max) : null;
        $row = [
            'kind' => $kind,
            'label' => $label === '' ? null : $label,
            'new_tab' => ($node['new_tab'] ?? false) === true,
            'css_class' => ($class = $string('css_class', 100)) !== null && preg_match('/^[A-Za-z0-9_ -]+$/', $class) === 1 ? $class : null,
            'shown_on' => in_array($node['shown_on'] ?? null, MenuItem::SHOWN, true) ? $node['shown_on'] : 'all',
            'panel_id' => $string('panel_id', 26),
            'entry_id' => null,
            'term_id' => null,
            'type_key' => null,
            'url' => null,
        ];
        $invalid = fn (): ValidationException => ValidationException::withMessages(['items' => __('content.menus.invalid_item', ['label' => $label === '' ? '?' : $label])]);

        switch ($kind) {
            case 'entry':
                $row['entry_id'] = DB::table('entries')->where('id', $node['entry_id'] ?? '')->value('id') ?? throw $invalid();
                break;
            case 'term':
                $row['term_id'] = DB::table('terms')->where('id', $node['term_id'] ?? '')->value('id') ?? throw $invalid();
                break;
            case 'archive':
                $row['type_key'] = ($key = $string('type_key', 64)) !== null && preg_match('/^[a-z][a-z0-9_-]*$/', $key) === 1 ? $key : throw $invalid();
                break;
            case 'url':
                $url = $string('url', 1000);
                // A path, an anchor, a web, mail or phone address; never javascript:.
                $row['url'] = $url !== null && preg_match('~^(/|#|https?://|mailto:|tel:)~i', $url) === 1 ? $url : throw $invalid();
                $row['label'] ?? throw $invalid();
                break;
            case 'label':
                $row['label'] ?? throw $invalid();
                break;
            default:
                throw $invalid();
        }

        return $row;
    }
}
