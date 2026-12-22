<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Styles\StyleCompiler;

final class BlockTree
{
    /**
     * Files the elements show: media settings and background images.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<string>
     */
    public static function mediaIds(array $tree): array
    {
        $ids = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            foreach (is_array($node['settings'] ?? null) ? $node['settings'] : [] as $value) {
                if (is_string($value) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $value) === 1) {
                    $ids[] = $value;
                }
            }

            foreach (is_array($node['style'] ?? null) ? $node['style'] : [] as $values) {
                $image = is_array($values) ? ($values['background-image'] ?? null) : null;

                if (is_string($image) && preg_match('/^media:([0-9a-hjkmnp-tv-z]{26})$/', $image, $match) === 1) {
                    $ids[] = $match[1];
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
