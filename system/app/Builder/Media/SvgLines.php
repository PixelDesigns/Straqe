<?php

declare(strict_types=1);

namespace App\Builder\Media;

use DOMDocument;
use DOMElement;

/**
 * The lines of an uploaded SVG, for an icon that draws itself. The file never
 * gets into the page: only the numbers of its shapes are read, and a drawing
 * of our own is written from them. What is not a known shape, attribute or
 * number is left out: no script, style, link, picture or outside address can
 * come through (D-172).
 */
final class SvgLines
{
    /** Bigger files are not icons. */
    public const int MAX_BYTES = 200_000;

    private const int MAX_SHAPES = 400;

    private const int MAX_DEPTH = 20;

    private const string NUMBER = '-?(?:[0-9]+\.?[0-9]*|\.[0-9]+)(?:[eE][-+]?[0-9]{1,3})?';

    /** Each shape with the attributes that make it, and what they may hold. */
    private const array SHAPES = [
        'path' => ['d' => 'path'],
        'line' => ['x1' => 'number', 'y1' => 'number', 'x2' => 'number', 'y2' => 'number'],
        'polyline' => ['points' => 'points'],
        'polygon' => ['points' => 'points'],
        'circle' => ['cx' => 'number', 'cy' => 'number', 'r' => 'number'],
        'ellipse' => ['cx' => 'number', 'cy' => 'number', 'rx' => 'number', 'ry' => 'number'],
        'rect' => ['x' => 'number', 'y' => 'number', 'width' => 'number', 'height' => 'number', 'rx' => 'number', 'ry' => 'number'],
    ];

    /** @var array<string, array<string, string>> what the file's own classes say, by class name */
    private array $classes = [];

    private int $shapes = 0;

    /** @return string an <svg> of our own, '' when there is nothing to draw */
    public static function draw(string $svg): string
    {
        return (new self)->read($svg);
    }

    private function read(string $svg): string
    {
        // No document type: entities could make a small file endless.
        if (strlen($svg) > self::MAX_BYTES || stripos($svg, '<!ENTITY') !== false) {
            return '';
        }

        $document = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $read = $svg !== '' && $document->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $root = $document->documentElement;

        if (! $read || $root === null || $root->localName !== 'svg') {
            return '';
        }

        foreach ($document->getElementsByTagName('style') as $style) {
            preg_match_all('/\.([A-Za-z][A-Za-z0-9_-]*)[^{}]*\{([^{}]*)\}/', $style->textContent, $rules, PREG_SET_ORDER);

            foreach ($rules as $rule) {
                $this->classes[$rule[1]] = [...$this->classes[$rule[1]] ?? [], ...self::declarations($rule[2])];
            }
        }

        $box = self::box($root);
        $inner = $box === null ? '' : $this->children($root, ['fill' => 'black', 'stroke' => 'none', 'stroke-width' => '1'], 0);

        return $inner === '' ? '' : '<svg class="b-icon-svg b-icon-lines" xmlns="http://www.w3.org/2000/svg" viewBox="'.$box.'" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$inner.'</svg>';
    }

    private static function box(DOMElement $root): ?string
    {
        if (preg_match('/^\s*('.self::NUMBER.')[\s,]+('.self::NUMBER.')[\s,]+('.self::NUMBER.')[\s,]+('.self::NUMBER.')\s*$/', $root->getAttribute('viewBox'), $match) === 1) {
            return "{$match[1]} {$match[2]} {$match[3]} {$match[4]}";
        }

        $sizes = array_map(fn (string $name): float => (float) $root->getAttribute($name), ['width', 'height']);

        return $sizes[0] > 0 && $sizes[1] > 0 ? "0 0 {$sizes[0]} {$sizes[1]}" : null;
    }

    /** @param array<string, string> $paint of what is around it */
    private function children(DOMElement $parent, array $paint, int $depth): string
    {
        $html = '';

        foreach ($depth > self::MAX_DEPTH ? [] : iterator_to_array($parent->childNodes, false) as $child) {
            if (! $child instanceof DOMElement || $this->shapes >= self::MAX_SHAPES) {
                continue;
            }

            $own = $this->paint($child, $paint);

            if (($own['display'] ?? '') === 'none') {
                continue;
            }

            $moved = self::transform($child->getAttribute('transform'));

            if ($child->localName === 'g') {
                $inside = $this->children($child, $own, $depth + 1);
                $html .= $inside === '' || $moved === '' ? $inside : "<g{$moved}>{$inside}</g>";
            } elseif (isset(self::SHAPES[$child->localName ?? ''])) {
                $html .= $this->shape($child, $own, $moved);
            }
        }

        return $html;
    }

    /** @param array<string, string> $paint */
    private function shape(DOMElement $element, array $paint, string $moved): string
    {
        $attributes = '';

        foreach (self::SHAPES[(string) $element->localName] as $name => $kind) {
            $value = trim((string) preg_replace('/\s+/', ' ', $element->getAttribute($name)));

            if ($value !== '' && preg_match(match ($kind) {
                'path' => '/^[MmLlHhVvCcSsQqTtAaZz0-9eE ,.+-]+$/',
                'points' => '/^[0-9eE ,.+-]+$/',
                default => '/^'.self::NUMBER.'$/',
            }, $value) === 1) {
                $attributes .= " {$name}=\"{$value}\"";
            }
        }

        // Neither line nor surface: nothing would show.
        if ($attributes === '' || ($paint['fill'] === 'none' && $paint['stroke'] === 'none')) {
            return '';
        }

        $this->shapes++;
        $width = $paint['stroke'] !== 'none' && preg_match('/^('.self::NUMBER.')(?:px)?$/', $paint['stroke-width'], $match) === 1 ? $match[1] : '';

        // A surface shows up after its outline was drawn; one without a line gets a thin one for that.
        return "<{$element->localName}{$attributes}{$moved}".($width === '' ? ' stroke="none"' : " stroke-width=\"{$width}\"")
            .($paint['fill'] === 'none' ? '' : ' fill="currentColor"'.($width === '' ? ' data-surface' : '')).'/>';
    }

    /**
     * @param  array<string, string>  $around
     * @return array<string, string>
     */
    private function paint(DOMElement $element, array $around): array
    {
        $own = [];

        foreach (['fill', 'stroke', 'stroke-width', 'display'] as $name) {
            if ($element->hasAttribute($name)) {
                $own[$name] = strtolower(trim($element->getAttribute($name)));
            }
        }

        foreach (preg_split('/\s+/', $element->getAttribute('class')) ?: [] as $class) {
            $own = [...$own, ...$this->classes[$class] ?? []];
        }

        return [...$around, ...$own, ...self::declarations($element->getAttribute('style'))];
    }

    /** @return array<string, string> */
    private static function declarations(string $css): array
    {
        $found = [];

        foreach (explode(';', $css) as $declaration) {
            $parts = explode(':', $declaration, 2);

            if (count($parts) === 2 && in_array($name = strtolower(trim($parts[0])), ['fill', 'stroke', 'stroke-width', 'display'], true)) {
                $found[$name] = strtolower(trim($parts[1]));
            }
        }

        return $found;
    }

    private static function transform(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/', ' ', $value));

        return preg_match('/^(?:(?:matrix|translate|scale|rotate|skewX|skewY) ?\([0-9eE ,.+-]+\)[ ,]?)+$/', $value) === 1 ? " transform=\"{$value}\"" : '';
    }
}
