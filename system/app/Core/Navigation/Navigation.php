<?php

declare(strict_types=1);

namespace App\Core\Navigation;

use App\Core\Models\User;
use Closure;

/**
 * Admin menu. Each domain registers its own items with the capability they
 * need; the same list feeds the sidebar and the Cmd+K search.
 *
 * Items can be put into a section, which opens as a submenu (Settings,
 * Users, a content type with its taxonomies). A section of which the user
 * may see one item only shows as that item, under the name of the section.
 */
final class Navigation
{
    /** @var list<array{group: string, key: string, route: string, icon: string, capability: string|null, order: int, parameters: list<string>, section: string|null}> */
    private array $items = [];

    /** @var array<string, array{group: string, title: string, icon: string, order: int}> */
    private array $sections = [];

    /** @var list<Closure(self): void> run on every build, for items that can change meanwhile */
    private array $dynamic = [];

    /** For items that depend on what is switched on, like the content types. */
    public function registerUsing(Closure $callback): void
    {
        $this->dynamic[] = $callback;
    }

    /**
     * A submenu. Its place in the group comes from $order, its link from its first item.
     *
     * @param  string  $title  key in lang core.nav, or the title itself
     */
    public function section(string $key, string $group, string $title, string $icon, int $order): void
    {
        $this->sections[$key] = compact('group', 'title', 'icon', 'order');
    }

    /**
     * @param  string  $group  key in lang core.nav_groups
     * @param  string  $key  key in lang core.nav, or the title itself
     * @param  string  $icon  key in resources/js/lib/icons.ts
     * @param  list<string>  $parameters  of the route
     * @param  string|null  $section  key of a section(); the group is taken from it
     */
    public function register(string $group, string $key, string $route, string $icon, ?string $capability, int $order, array $parameters = [], ?string $section = null): void
    {
        $this->items[] = compact('group', 'key', 'route', 'icon', 'capability', 'order', 'parameters', 'section');
    }

    /** @return list<array{label: string, items: list<array{title: string, href: string, icon: string, children?: list<array{title: string, href: string}>}>}> */
    public function for(User $user): array
    {
        return $this->withDynamic(fn (): array => $this->build($user));
    }

    /**
     * Every page of the menu, whoever asks, with the right it needs.
     *
     * @return array<string, array{title: string, capability: string|null}> by its route
     */
    public function all(): array
    {
        return $this->withDynamic(function (): array {
            $items = $this->items;
            usort($items, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

            $pages = [];

            foreach ($items as $item) {
                $section = $this->sections[$item['section'] ?? '']['title'] ?? null;
                $pages[implode('/', [$item['route'], ...$item['parameters']])] = [
                    'title' => ($section === null ? '' : self::title($section).' › ').self::title($item['key']),
                    'capability' => $item['capability'],
                ];
            }

            return $pages;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    private function withDynamic(Closure $build): mixed
    {
        [$items, $sections] = [$this->items, $this->sections];

        foreach ($this->dynamic as $callback) {
            $callback($this);
        }

        try {
            return $build();
        } finally {
            // The dynamic ones are added again for the next build.
            [$this->items, $this->sections] = [$items, $sections];
        }
    }

    /** @return list<array{label: string, items: list<array{title: string, href: string, icon: string, children?: list<array{title: string, href: string}>}>}> */
    private function build(User $user): array
    {
        $visible = array_filter(
            $this->items,
            fn (array $item): bool => $item['capability'] === null || $user->hasCapability($item['capability']),
        );
        usort($visible, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        /** @var array<string, list<array{order: int, entry: array{title: string, href: string, icon: string, children?: list<array{title: string, href: string}>}}>> $byGroup */
        $byGroup = [];
        /** @var array<string, list<array{title: string, href: string}>> $children */
        $children = [];

        foreach ($visible as $item) {
            $link = ['title' => self::title($item['key']), 'href' => route($item['route'], $item['parameters'], absolute: false)];

            if ($item['section'] !== null && isset($this->sections[$item['section']])) {
                $children[$item['section']][] = $link;
            } else {
                $byGroup[$item['group']][] = ['order' => $item['order'], 'entry' => [...$link, 'icon' => $item['icon']]];
            }
        }

        foreach ($children as $key => $links) {
            $section = $this->sections[$key];
            $entry = count($links) === 1
                ? ['title' => self::title($section['title']), 'href' => $links[0]['href'], 'icon' => $section['icon']]
                : ['title' => self::title($section['title']), 'href' => $links[0]['href'], 'icon' => $section['icon'], 'children' => $links];
            $byGroup[$section['group']][] = ['order' => $section['order'], 'entry' => $entry];
        }

        $groups = [];

        foreach (['content', 'design', 'site', 'system', ...array_keys($byGroup)] as $group) {
            if (! isset($byGroup[$group]) || isset($groups[$group])) {
                continue;
            }

            $entries = $byGroup[$group];
            usort($entries, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
            $groups[$group] = ['label' => __("core.nav_groups.{$group}"), 'items' => array_column($entries, 'entry')];
        }

        return array_values($groups);
    }

    private static function title(string $key): string
    {
        return trans()->has("core.nav.{$key}") ? __("core.nav.{$key}") : $key;
    }
}
