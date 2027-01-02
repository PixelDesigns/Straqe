<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Styles\StyleCompiler;
use App\Core\System\Value;

/**
 * The JavaScript of the Code element (D-194). It never stands where the
 * element is drawn: the page puts it before </body>, held back until
 * consent where it was set so (PageExtras). Writing one needs the right
 * "developer.code", like the scripts of a page.
 */
final class ElementCode
{
    public const string TYPE = 'code';

    /** The script as it is stored, without the tag somebody pasted around it; null where it would leave its own tag. */
    public static function clean(string $script): ?string
    {
        $script = trim(str_replace("\r\n", "\n", $script));

        if (preg_match('/^<script(?:\s+type=["\']?(?:text\/javascript|application\/javascript)["\']?)?\s*>(.*)<\/script\s*>$/is', $script, $match) === 1) {
            $script = trim($match[1]);
        }

        return preg_match('/<\/?script|<!--/i', $script) === 1 ? null : $script;
    }

    /**
     * What the elements of a page run, each once however often it is drawn.
     * In a block of its own: two elements may both have a "const box".
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<array{end: string, run: string}>
     */
    public static function scripts(array $tree): array
    {
        $found = [];

        foreach (self::written($tree) as $id => [$script, $run]) {
            $clean = self::clean($script);

            if ($clean !== null && $clean !== '') {
                $found[$id] = ['end' => "<script>{\n{$clean}\n}</script>", 'run' => $run];
            }
        }

        return array_values($found);
    }

    /**
     * Whether every script in a tree was in the stored one already, with the
     * same condition: somebody without the right may move or copy it there.
     *
     * @param  list<array<string, mixed>>  $tree
     * @param  list<array<string, mixed>>  $stored
     */
    public static function isKnown(array $tree, array $stored): bool
    {
        $known = array_values(self::written($stored));

        foreach (self::written($tree) as $script) {
            if (! in_array($script, $known, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $tree
     * @return array<string, array{string, string}> the script and when it runs, by element
     */
    private static function written(array $tree): array
    {
        $found = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            $settings = (array) ($node['settings'] ?? []);
            $script = $settings['js'] ?? null;

            if (($node['type'] ?? null) === self::TYPE && is_string($script) && trim($script) !== '') {
                $run = $settings['run'] ?? null;
                $found[Value::string($node['id'])] = [$script, in_array($run, ['statistics', 'marketing'], true) ? $run : 'necessary'];
            }
        }

        return $found;
    }
}
