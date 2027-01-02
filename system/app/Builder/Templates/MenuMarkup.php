<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Elements\ElementRegistry;
use App\Builder\Rendering\Html;
use App\Builder\Styles\StyleCompiler;
use App\Content\Menus\Menu;
use App\Content\Menus\MenuTree;
use App\Core\System\Value;

/**
 * The lists of the menu elements, drawn by the server before the page
 * (MENUS-FORMS.md 3.): both renderers only put this HTML in place, so the
 * builder and the public page stay byte-equal (RenderContext::$menus).
 */
final readonly class MenuMarkup
{
    /** Tells that something opens under the item; the Menu element draws it (triangle, icon or an own picture). */
    private const string ARROW = '<span class="b-menu-arrow" aria-hidden="true"></span>';

    public function __construct(private ElementRegistry $elements, private MenuTree $menus) {}

    /**
     * The menus the trees show, by menu id.
     *
     * @param  list<array<string, mixed>>  $tree  every tree of the page, global sections included
     * @param  string  $path  the page's own address, for aria-current
     * @return array<string, string>
     */
    public function forTree(array $tree, string $path): array
    {
        $ids = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            $definition = $this->elements->find(Value::string($node['type'] ?? ''));
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            foreach ($definition === null ? [] : $definition->settings as $setting) {
                if ($setting['type'] === 'menu' && is_string($settings[$setting['key']] ?? null)) {
                    $ids[] = $settings[$setting['key']];
                }
            }
        }

        return $this->for(array_values(array_unique($ids)), $path);
    }

    /**
     * Every menu, for the builder: another one may be picked any time.
     *
     * @return array<string, string>
     */
    public function all(string $path): array
    {
        return $this->for(Value::strings(Menu::query()->pluck('id')->all()), $path);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function for(array $ids, string $path): array
    {
        $markup = [];

        foreach ($ids as $id) {
            $menu = $this->menus->resolve($id);

            if ($menu !== null) {
                $markup[$id] = $this->list($menu['items'], $path, 'b-menu-list');
            }
        }

        return $markup;
    }

    /** @param  list<array<string, mixed>>  $items */
    private function list(array $items, string $path, string $class): string
    {
        if ($items === []) {
            return '';
        }

        $html = '<ul class="'.$class.'">';

        foreach ($items as $item) {
            /** @var list<array<string, mixed>> $children */
            $children = $item['children'];
            $url = is_string($item['url']) ? $item['url'] : null;
            $current = $url !== null && self::same($url, $path);
            // A section made in the builder; where it has no room (a phone), the list under the item is shown, if there is one.
            $panel = is_string($item['panel']) ? $item['panel'] : null;
            $opens = $children !== [] || $panel !== null;
            $classes = 'b-menu-item'.($opens ? ' has-children' : '').($panel === null ? '' : ' has-panel').(self::within($children, $path) ? ' is-current-parent' : '')
                .(in_array($item['shown_on'], ['phone', 'desktop'], true) ? " only-{$item['shown_on']}" : '');
            $extra = trim(Value::string($item['class']));
            $label = Html::escape(Value::string($item['label'])).($opens ? self::ARROW : '');
            $html .= '<li class="'.$classes.($extra === '' ? '' : ' '.Html::escape($extra)).'">';
            // A label over a submenu takes the focus, so the submenu opens from the keyboard too.
            $html .= $url === null
                ? (! $opens ? '<span class="b-menu-link">'.$label.'</span>' : '<button class="b-menu-link" type="button">'.$label.'</button>')
                : '<a class="b-menu-link" href="'.Html::escape($url).'"'.($current ? ' aria-current="page"' : '').($item['new_tab'] === true ? ' target="_blank" rel="noopener"' : '').'>'.$label.'</a>';
            $html .= $this->list($children, $path, 'b-menu-sub').($panel === null ? '' : self::panel($panel)).'</li>';
        }

        return $html.'</ul>';
    }

    /** Its place: the renderers draw the section there (BlockRenderer::PANEL). */
    private static function panel(string $id): string
    {
        return "<!--panel:{$id}-->";
    }

    /** @param  list<array<string, mixed>>  $items */
    private static function within(array $items, string $path): bool
    {
        foreach ($items as $item) {
            /** @var list<array<string, mixed>> $children */
            $children = $item['children'];

            if ((is_string($item['url']) && self::same($item['url'], $path)) || self::within($children, $path)) {
                return true;
            }
        }

        return false;
    }

    private static function same(string $url, string $path): bool
    {
        return $path !== '' && rtrim($url, '/') === rtrim($path, '/');
    }
}
