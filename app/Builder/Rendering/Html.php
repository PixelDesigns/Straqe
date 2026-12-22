<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/** Escaping and safe values for the templates. Mirrored in resources/js/builder/html.ts. */
final class Html
{
    public static function escape(string $text): string
    {
        return strtr($text, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;']);
    }

    /** Web addresses, mail, phone, and paths of this site. Anything else (javascript:) is dropped. */
    public static function safeHref(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || preg_match('/[\x00-\x1f]/', $url) === 1) {
            return null;
        }

        if (preg_match('/^(?:https?:|mailto:|tel:)/i', $url) === 1
            || (str_starts_with($url, '/') && ! str_starts_with($url, '//'))
            || str_starts_with($url, '#')
            || str_starts_with($url, '?')
        ) {
            return $url;
        }

        return null;
    }

    public static function isAttributeName(string $name): bool
    {
        return preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]{0,63}$/', $name) === 1
            && preg_match('/^on/i', $name) !== 1
            && ! in_array(strtolower($name), ['id', 'class', 'style', 'href', 'src', 'srcset', 'srcdoc', 'formaction', 'action'], true);
    }

    public static function isCssId(string $id): bool
    {
        return preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/', $id) === 1;
    }
}
