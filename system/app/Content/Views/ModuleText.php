<?php

declare(strict_types=1);

namespace App\Content\Views;

/**
 * A text of a module's page that its template may change (the message of
 * an empty cart): marked in the HTML, put in place by the builder's
 * renderers (BlockRenderer::texts, render.ts) from the element's settings
 * of the same name.
 */
final class ModuleText
{
    /** The texts an element can change. */
    public const array KEYS = ['message', 'button'];

    /** @param string $text plain text, escaped here */
    public static function mark(string $key, string $text): string
    {
        return "<!--cms-text:{$key}-->".e($text).'<!--/cms-text-->';
    }
}
