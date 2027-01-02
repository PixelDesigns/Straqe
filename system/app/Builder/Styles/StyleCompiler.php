<?php

declare(strict_types=1);

namespace App\Builder\Styles;

use App\Builder\Blocks\ElementCode;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Rendering\BlockRenderer;
use App\Core\System\Value;

/**
 * Writes the CSS of an element tree. The order is fixed, so the same tree
 * always gives the same bytes, here and in resources/js/builder/styles.ts:
 *
 *   1. the default CSS of each element type used, in the order of the types,
 *   2. every element without a breakpoint, then its states,
 *   3. one media query per breakpoint, largest first,
 *   4. the custom CSS of the elements.
 *
 * A page puts the design system (DesignCompiler) between 1 and 2-4, so a
 * global class beats a default, and an element's own style beats both.
 */
final readonly class StyleCompiler
{
    /** Not a pseudo-class of its own: the mouse is over the parent, or over the card (link-box) the element is in. */
    private const string PARENT_HOVER = ':parent-hover';

    /** Not a CSS property of its own: a gradient drawn over the background picture. */
    private const string OVERLAY = 'background-overlay';

    /** The page has been scrolled: a small script marks it on <html> (a header that changes). */
    private const string SCROLLED = ':scrolled';

    /** In the dark mode only (D-174): stronger than a plain value of a smaller screen, as strong as ":hover". */
    private const string DARK = ':dark';

    public function __construct(private ElementRegistry $elements, private StyleCatalog $catalog) {}

    /**
     * @param  list<array<string, mixed>>  $tree
     * @param  array<string, array{url: string}>  $media  by id, for background images
     * @param  array<string, list<array<string, mixed>>>  $sections  trees of the global sections by entry id
     */
    public function compile(array $tree, array $media = [], array $sections = []): string
    {
        return implode("\n", array_filter([$this->compileDefaults($tree, $sections), $this->compileElements($tree, $media, $sections)], fn (string $part): bool => $part !== ''));
    }

    /**
     * The default CSS of the element types used. On a page it comes first,
     * before the design system: a global class has to win over a default.
     *
     * @param  list<array<string, mixed>>  $tree
     * @param  array<string, list<array<string, mixed>>>  $sections  trees of the global sections by entry id
     */
    public function compileDefaults(array $tree, array $sections = []): string
    {
        $used = array_unique(array_map(fn (array $node): string => Value::string($node['type'] ?? ''), $this->valid($tree, $sections)));
        $parts = [];

        foreach ($this->elements->all() as $type => $definition) {
            if ($definition->css !== '' && in_array($type, $used, true)) {
                $parts[] = $definition->css;
            }
        }

        return implode("\n", $parts);
    }

    /**
     * The own styles of the elements. On a page they come last.
     *
     * @param  list<array<string, mixed>>  $tree
     * @param  array<string, array{url: string}>  $media
     * @param  array<string, list<array<string, mixed>>>  $sections
     */
    public function compileElements(array $tree, array $media = [], array $sections = []): string
    {
        $targets = [];

        foreach ($this->valid($tree, $sections) as $node) {
            $targets[] = ['selector' => '.e-'.Value::string($node['id']), 'style' => $node['style'] ?? [], 'css' => $node['css'] ?? null];
            array_push($targets, ...$this->partTargets('.e-'.Value::string($node['id']), Value::string($node['type'] ?? ''), $node['style'] ?? []));

            // The CSS typed beside its HTML (D-194).
            if (($node['type'] ?? null) === ElementCode::TYPE && is_array($node['settings'] ?? null) && isset($node['settings']['css'])) {
                $targets[] = ['selector' => '.e-'.Value::string($node['id']), 'style' => [], 'css' => $node['settings']['css']];
            }
        }

        return implode("\n", $this->compileTargets($targets, $media));
    }

    /**
     * The pieces of an element with styles of their own (element.json "parts":
     * the title of an accordion's rows, their numbers …).
     *
     * @return list<array{selector: string, style: array<mixed>}>
     */
    public function partTargets(string $selector, string $type, mixed $style): array
    {
        $parts = is_array($style) ? ($this->elements->find($type)->parts ?? []) : [];
        $targets = [];

        foreach ($parts as $part) {
            $own = [];

            foreach ($style as $key => $values) {
                if (str_starts_with((string) $key, $part['key'].'/')) {
                    $own[substr((string) $key, strlen($part['key']) + 1)] = $values;
                }
            }

            if ($own !== []) {
                $targets[] = ['selector' => str_replace('&', $selector, $part['selector']), 'style' => $own];
            }
        }

        return $targets;
    }

    /**
     * Every element with a valid id, the ones of the global sections in
     * their place: right after the element that shows them.
     *
     * @param  list<array<string, mixed>>  $tree
     * @param  array<string, list<array<string, mixed>>>  $sections
     * @param  list<string>  $within
     * @return list<array<string, mixed>>
     */
    private function valid(array $tree, array $sections, array $within = []): array
    {
        $nodes = [];

        foreach ($tree as $node) {
            if (! BlockRenderer::isId($node['id'] ?? null)) {
                continue;
            }

            $nodes[] = $node;
            $definition = $this->elements->find(Value::string($node['type'] ?? ''));
            $embeds = $definition?->embeds;
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
            $sectionId = match ($embeds) {
                null => null,
                BlockRenderer::CONTENT => BlockRenderer::CONTENT,
                default => $settings[$embeds] ?? null,
            };

            if (is_string($sectionId) && ! in_array($sectionId, $within, true) && count($within) < BlockRenderer::MAX_EMBEDDED) {
                array_push($nodes, ...$this->valid($sections[$sectionId] ?? [], $sections, [...$within, $sectionId]));
            }

            // The sections that drop down in a menu (BuilderSections::treesFor).
            if (($node['type'] ?? null) === 'menu' && is_string($settings['menu'] ?? null)) {
                array_push($nodes, ...$this->valid($sections["menu:{$settings['menu']}"] ?? [], $sections, $within));
            }

            /** @var list<array<string, mixed>> $children */
            $children = is_array($node['children'] ?? null) ? $node['children'] : [];
            array_push($nodes, ...$this->valid($children, $sections, $within));
        }

        return $nodes;
    }

    /**
     * Rules for anything with a style map: elements, global classes, the base
     * styles of the design system. Each target is plain first, then every
     * breakpoint in one media query, then the custom CSS ("%root%" is the selector).
     *
     * @param  list<array{selector: string, style: mixed, css?: mixed}>  $targets
     * @param  array<string, array{url: string}>  $media
     * @return list<string>
     */
    public function compileTargets(array $targets, array $media = []): array
    {
        $parts = [];

        foreach ($targets as $target) {
            array_push($parts, ...$this->rules($target, '', $media));
        }

        foreach ($this->catalog->breakpoints() as $breakpoint) {
            $rules = [];

            foreach ($targets as $target) {
                array_push($rules, ...$this->rules($target, "@{$breakpoint['key']}", $media));
            }

            if ($rules !== []) {
                $parts[] = "@media (max-width:{$breakpoint['max']}px){".implode('', $rules).'}';
            }
        }

        foreach ($targets as $target) {
            $css = $target['css'] ?? null;

            if (is_string($css) && trim($css) !== '' && StyleValue::isSafeCss($css)) {
                $parts[] = trim(str_replace('%root%', $target['selector'], $css));
            }
        }

        return $parts;
    }

    /**
     * The rules of one target for one breakpoint ("" for none): the plain one, then the states.
     *
     * @param  array{selector: string, style: mixed, css?: mixed}  $target
     * @param  array<string, array{url: string}>  $media
     * @return list<string>
     */
    private function rules(array $target, string $breakpoint, array $media): array
    {
        $style = is_array($target['style']) ? $target['style'] : [];
        $selector = $target['selector'];
        $rules = [];

        foreach (['', ...$this->catalog->states()] as $state) {
            $key = $breakpoint === '' ? ($state === '' ? 'base' : $state) : $breakpoint.$state;
            $values = $style[$key] ?? null;

            // Most elements have a few of the many screens and states.
            if (! is_array($values) || $values === []) {
                continue;
            }

            $base = $key !== 'base' && is_array($style['base'] ?? null) ? $style['base'] : [];

            // The picture and its overlay are one declaration: where only one changes, the other comes from the base.
            foreach ([['background-image', self::OVERLAY], [self::OVERLAY, 'background-image']] as [$own, $other]) {
                // "none" takes the whole background off, its overlay too.
                if (isset($values[$own]) && $values[$own] !== 'none' && ! isset($values[$other]) && isset($base[$other])) {
                    $values[$other] = $base[$other];
                }
            }

            $declarations = $this->declarations($values, $media);

            if ($declarations !== '') {
                $rules[] = self::withState($selector, $state)."{{$declarations}}";
            }
        }

        return $rules;
    }

    /** As strong as ":hover": the card is in ":where()", so what comes later still wins. */
    private static function withState(string $selector, string $state): string
    {
        return match ($state) {
            self::PARENT_HOVER => ":where(.b-link-box):hover {$selector},:hover>{$selector}",
            self::DARK => ".cms-dark {$selector}",
            self::SCROLLED => ":where(.cms-scrolled) {$selector}",
            default => self::before($selector, $state),
        };
    }

    /** ".title::after" under the mouse is ".title:hover::after". */
    private static function before(string $selector, string $state): string
    {
        $at = $state === '' ? false : strpos($selector, '::');

        return $at === false ? $selector.$state : substr($selector, 0, $at).$state.substr($selector, $at);
    }

    /**
     * @param  array<mixed>  $values
     * @param  array<string, array{url: string}>  $media
     */
    private function declarations(array $values, array $media): string
    {
        $declarations = [];
        $pictured = false;
        $properties = $this->catalog->properties();
        // A gradient over the background picture: both go into one background-image.
        $overlay = is_string($values[self::OVERLAY] ?? null) && isset($properties[self::OVERLAY]) && StyleValue::isValid($properties[self::OVERLAY], trim($values[self::OVERLAY])) ? trim($values[self::OVERLAY]) : null;

        // Only what is set, in the order of the catalog.
        foreach (array_intersect_key($properties, $values) as $name => $property) {
            $value = $values[$name];

            if (! is_string($value) || ! StyleValue::isValid($property, trim($value))) {
                continue;
            }

            $value = trim($value);

            if ($name === self::OVERLAY) {
                // Over a background video too (.b-bg in base.css).
                $declarations[] = "--b-overlay:{$value}";

                // Alone it is the background itself (the order of config.json: the picture comes first).
                if (! $pictured) {
                    $declarations[] = "background-image:{$value}";
                }

                continue;
            }

            if (str_starts_with($value, 'media:')) {
                $url = $media[substr($value, 6)]['url'] ?? null;

                if ($url === null) {
                    continue;
                }

                $value = 'url("'.str_replace(['"', '\\', "\n"], '', $url).'")';
            }

            if ($name === 'background-image') {
                $pictured = true;
                $value = $overlay === null ? $value : "{$overlay},{$value}";
            }

            // Safari knew it only with the prefix until version 18.
            if ($name === 'backdrop-filter') {
                $declarations[] = "-webkit-{$name}:{$value}";
            }

            $declarations[] = "{$name}:{$value}";
        }

        return implode(';', $declarations);
    }

    /**
     * Every element in document order.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<array<string, mixed>>
     */
    public static function flatten(array $tree): array
    {
        $nodes = [];

        foreach ($tree as $node) {
            $nodes[] = $node;
            /** @var list<array<string, mixed>> $children */
            $children = is_array($node['children'] ?? null) ? $node['children'] : [];
            array_push($nodes, ...self::flatten($children));
        }

        return $nodes;
    }
}
