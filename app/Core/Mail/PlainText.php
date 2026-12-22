<?php

declare(strict_types=1);

namespace App\Core\Mail;

/**
 * A visitor's words in a Markdown mail of the site: exactly as they were
 * typed. Escaping HTML is not enough, "[Jóváhagyás](https://…)" would
 * become a link in an official letter.
 */
final class PlainText
{
    private const string MARKUP = '\\`*_{}[]()<>#+-.!|~=:';

    /** One line, anywhere in the template. */
    public static function inline(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return (string) preg_replace_callback('/&(?:[a-z]+|#\d+);|./us', fn (array $match): string => strlen($match[0]) === 1 && str_contains(self::MARKUP, $match[0]) ? '&#'.ord($match[0]).';' : $match[0], e($text));
    }

    /** Paragraphs and line breaks kept, as HTML that Markdown leaves alone. */
    public static function html(string $text): string
    {
        $blocks = array_filter(array_map(trim(...), preg_split('/\n\s*\n/', str_replace(["\r\n", "\r"], "\n", $text)) ?: []), fn (string $block): bool => $block !== '');

        return implode('', array_map(fn (string $block): string => '<p>'.implode('<br>', array_map(self::inline(...), explode("\n", $block))).'</p>', $blocks));
    }
}
