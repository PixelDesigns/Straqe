<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Elements\ElementDefinition;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Styles\StyleCompiler;
use App\Core\System\Value;

/**
 * What a client may change in a builder tree (BUILDER.md 9.), enforced on
 * save whatever the browser sends:
 *
 * - the content of the elements (texts, images, links, lists), unless the
 *   element or one above it is locked, and never a binding to an entry,
 * - the order of the top-level sections, deleting the unlocked ones,
 * - new top-level sections, if shaped exactly like a section template
 *   allowed for clients.
 *
 * Everything else (styles, classes, tags, attributes, the structure inside
 * a section) comes from the stored tree.
 */
final readonly class ClientTree
{
    /** Setting types that hold content; a setting can opt out with "client": false. */
    public const array CONTENT_TYPES = ['text', 'textarea', 'richtext', 'list', 'media', 'gallery', 'link', 'number', 'points', 'table'];

    public function __construct(private ElementRegistry $elements) {}

    /**
     * @param  list<array<string, mixed>>  $stored  the saved tree
     * @param  list<array<string, mixed>>  $submitted  the validated tree from the browser
     * @param  list<array<string, mixed>>  $allowed  top-level nodes of the templates allowed for clients
     * @return list<array<string, mixed>>
     */
    public function merge(array $stored, array $submitted, array $allowed): array
    {
        $stored = self::plain($stored);
        $submitted = self::plain($submitted);
        $sent = [];

        foreach (StyleCompiler::flatten($submitted) as $node) {
            $sent[Value::string($node['id'])] = $node;
        }

        $storedTop = [];

        foreach ($stored as $index => $node) {
            $storedTop[Value::string($node['id'])] = $index;
        }

        $shapes = array_map(fn (array $node): string => $this->shape($node), self::plain($allowed));
        $result = [];

        foreach ($submitted as $node) {
            $id = Value::string($node['id']);

            if (isset($storedTop[$id])) {
                $result[] = $this->withContent($stored[$storedTop[$id]], $sent);
                unset($storedTop[$id]);
            } elseif (in_array($this->shape($node), $shapes, true)) {
                $result[] = $this->withoutBindings($node);
            }
        }

        // A locked section stays, where it was.
        foreach ($storedTop as $index) {
            if (self::locked($stored[$index])) {
                array_splice($result, min($index, count($result)), 0, [$stored[$index]]);
            }
        }

        return $result;
    }

    /**
     * Whether a client may edit this setting of the element type.
     *
     * @param  array{type: string, client?: bool}  $setting
     */
    public static function isContent(array $setting): bool
    {
        return in_array($setting['type'], self::CONTENT_TYPES, true) && ($setting['client'] ?? true) !== false;
    }

    /**
     * The stored node with the content the browser sent for it, if allowed.
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, array<string, mixed>>  $sent
     * @return array<string, mixed>
     */
    private function withContent(array $node, array $sent): array
    {
        if (self::locked($node)) {
            return $node;
        }

        $definition = $this->elements->find(Value::string($node['type']));
        $incoming = $sent[Value::string($node['id'])] ?? null;

        if ($definition !== null && $incoming !== null && $incoming['type'] === $node['type']) {
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
            $offered = is_array($incoming['settings'] ?? null) ? $incoming['settings'] : [];

            foreach ($this->contentKeys($definition) as $key) {
                if (self::isBinding($settings[$key] ?? null)) {
                    continue;
                }

                if (array_key_exists($key, $offered) && ! self::isBinding($offered[$key])) {
                    $settings[$key] = $offered[$key];
                } else {
                    unset($settings[$key]);
                }
            }

            $node['settings'] = $settings;
        }

        if (is_array($node['children'] ?? null)) {
            /** @var list<array<string, mixed>> $children */
            $children = $node['children'];
            $node['children'] = array_map(fn (array $child): array => $this->withContent($child, $sent), $children);
        }

        return $node;
    }

    /**
     * A new section of a client: bindings to the entry are the developer's.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function withoutBindings(array $node): array
    {
        $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
        $node['settings'] = array_filter($settings, fn (mixed $value): bool => ! self::isBinding($value));

        if (is_array($node['children'] ?? null)) {
            /** @var list<array<string, mixed>> $children */
            $children = $node['children'];
            $node['children'] = array_map($this->withoutBindings(...), $children);
        }

        return $node;
    }

    /**
     * The node without its ids and content: two sections of the same
     * template give the same shape, whatever their texts.
     *
     * @param  array<string, mixed>  $node
     */
    private function shape(array $node): string
    {
        return (string) json_encode($this->shapeOf($node));
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function shapeOf(array $node): array
    {
        $definition = $this->elements->find(Value::string($node['type'] ?? ''));
        $content = $definition === null ? [] : $this->contentKeys($definition);
        $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
        $shape = $node;
        unset($shape['id'], $shape['label']);
        $shape['settings'] = array_diff_key($settings, array_flip($content));
        /** @var list<array<string, mixed>> $children */
        $children = is_array($node['children'] ?? null) ? $node['children'] : [];
        $shape['children'] = array_map($this->shapeOf(...), $children);

        return Value::map(self::sorted($shape));
    }

    /** @return list<string> */
    private function contentKeys(ElementDefinition $definition): array
    {
        return array_values(array_map(
            fn (array $setting): string => $setting['key'],
            array_filter($definition->settings, self::isContent(...)),
        ));
    }

    /** @param array<string, mixed> $node */
    private static function locked(array $node): bool
    {
        return ($node['locked'] ?? false) === true;
    }

    private static function isBinding(mixed $value): bool
    {
        return is_array($value) && array_key_exists('dynamic', $value);
    }

    /**
     * Arrays only (the validator gives objects for settings and styles).
     *
     * @param  array<mixed>  $tree
     * @return list<array<string, mixed>>
     */
    private static function plain(array $tree): array
    {
        /** @var list<array<string, mixed>> */
        return json_decode((string) json_encode(array_values($tree)), true) ?? [];
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sorted(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => is_array($item) ? self::sorted($item) : $item, $value);
    }
}
