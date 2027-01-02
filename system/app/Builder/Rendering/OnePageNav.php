<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Core\System\Value;

/**
 * The dots at the side of a page that lead through its sections (D-166):
 * plain links, so they work without a script too. The same as
 * builder/onePageNav.ts; the look is in resources/builder/one-page.css.
 */
final class OnePageNav
{
    /** What stands on its own at the top of a page. */
    private const array PARTS = ['section', 'container', 'block', 'global-section'];

    /**
     * Every part of the page gets an address to jump to.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<array<string, mixed>>
     */
    public static function named(array $tree): array
    {
        return array_map(fn (array $node): array => self::isPart($node) && ! Html::isCssId(is_string($node['cssId'] ?? null) ? $node['cssId'] : '') ? [...$node, 'cssId' => 'resz-'.Value::string($node['id'])] : $node, $tree);
    }

    /**
     * @param  list<array<string, mixed>>  $tree  from named()
     * @param  array<string, mixed>  $settings  PageSettings "onepage"
     * @param  array{nav: string, part: string}  $texts  the name of the whole, and of a part without a name ("Part :number")
     */
    public static function render(array $tree, array $settings, array $texts): string
    {
        $links = '';
        $number = 0;

        foreach ($tree as $node) {
            if (! self::isPart($node)) {
                continue;
            }

            $number++;
            $name = Html::escape(self::name($node) ?: str_replace(':number', (string) $number, $texts['part']));
            $links .= '<li><a href="#'.Value::string($node['cssId']).'"><span class="cms-op-mark" aria-hidden="true">'.(($settings['look'] ?? 'dots') === 'numbers' ? $number : '').'</span><span class="cms-op-name">'.$name.'</span></a></li>';
        }

        if ($number < 2) {
            return '';
        }

        $style = '';

        foreach (['color' => '--op-color', 'active' => '--op-active'] as $key => $variable) {
            $style .= is_string($settings[$key] ?? null) ? "{$variable}:{$settings[$key]};" : '';
        }

        return '<nav class="cms-op" aria-label="'.Html::escape($texts['nav']).'" data-look="'.Value::string($settings['look'] ?? 'dots').'" data-side="'.Value::string($settings['side'] ?? 'right').'"'
            .(($settings['tips'] ?? true) ? ' data-tips' : '').(($settings['snap'] ?? false) ? ' data-snap' : '').($style === '' ? '' : ' style="'.Html::escape($style).'"').'><ol>'.$links.'</ol></nav>';
    }

    /** @param array<string, mixed> $node */
    private static function isPart(array $node): bool
    {
        return in_array($node['type'] ?? null, self::PARTS, true);
    }

    /** @param array<string, mixed> $node the name given in the builder, for screen readers, or its first heading */
    private static function name(array $node): string
    {
        foreach ([$node['label'] ?? null, Value::array($node['a11y'] ?? null)['label'] ?? null, self::heading($node)] as $name) {
            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        }

        return '';
    }

    /** @param array<string, mixed> $node */
    private static function heading(array $node): string
    {
        $text = Value::array($node['settings'] ?? null)['text'] ?? null;

        // The name of a value ("{title}") says nothing to a visitor.
        if (($node['type'] ?? null) === 'heading' && is_string($text) && ! str_contains($text, '{')) {
            return InlineMarks::plain($text);
        }

        foreach (is_array($node['children'] ?? null) ? $node['children'] : [] as $child) {
            $found = is_array($child) ? self::heading(Value::map($child)) : '';

            if ($found !== '') {
                return $found;
            }
        }

        return '';
    }
}
