<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

/**
 * The style every page starts with (resources/builder/base.css): the reset,
 * then parts under a "when:" line, each only on a page whose markup has one
 * of the words named there. The builder's canvas takes the whole file.
 */
final class BaseCss
{
    /** @param string $html the page's own markup; empty for a page without elements */
    public static function for(string $html): string
    {
        /** @var list<string> $parts the reset, then the words of a part and the part, in turn */
        $parts = preg_split('/^\/\* when: ([a-z -]+) \*\/\n/m', self::whole(), flags: PREG_SPLIT_DELIM_CAPTURE);
        $css = $parts[0];

        for ($index = 1; $index < count($parts); $index += 2) {
            if (array_any(explode(' ', $parts[$index]), fn (string $word): bool => str_contains($html, $word))) {
                $css .= $parts[$index + 1];
            }
        }

        return trim($css);
    }

    private static function whole(): string
    {
        return (string) file_get_contents(resource_path('builder/base.css'));
    }
}
