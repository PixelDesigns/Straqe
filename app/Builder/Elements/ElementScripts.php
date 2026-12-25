<?php

declare(strict_types=1);

namespace App\Builder\Elements;

/** The longer scripts of the elements (resources/builder/scripts), as a page takes them. */
final class ElementScripts
{
    /** Without its comments and indents; they are whole lines in these files. */
    public static function inline(string $name): string
    {
        $lines = array_map(trim(...), explode("\n", (string) file_get_contents(resource_path("builder/scripts/{$name}.js"))));

        return implode("\n", array_filter($lines, fn (string $line): bool => $line !== '' && ! str_starts_with($line, '//')));
    }
}
