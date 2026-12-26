<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Rendering\ChartData;
use App\Builder\Rendering\Logos;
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
            foreach (is_array($node['settings'] ?? null) ? $node['settings'] : [] as $key => $value) {
                if ($key === 'logos') {
                    array_push($ids, ...Logos::mediaIds($value));

                    continue;
                }

                if ($key === 'points') {
                    array_push($ids, ...ChartData::mediaIds($value));

                    continue;
                }

                // One file, or the files of a gallery.
                foreach (is_array($value) && array_is_list($value) ? $value : [$value] as $id) {
                    if (is_string($id) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $id) === 1) {
                        $ids[] = $id;
                    }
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
