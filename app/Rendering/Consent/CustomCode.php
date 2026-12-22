<?php

declare(strict_types=1);

namespace App\Rendering\Consent;

/**
 * The site's own measuring code (a developer pastes it): every script in it
 * waits for consent like the built-in codes (D-095). Anything else in it
 * (an image pixel) would load at once, so the settings page warns about it.
 */
final class CustomCode
{
    /** @param  array{code: string, category: string}  $custom */
    public static function gated(array $custom): string
    {
        if ($custom['code'] === '') {
            return '';
        }

        $category = $custom['category'];

        // <script …> without a type, or with a JavaScript type, becomes inert until consent.
        return (string) preg_replace_callback('/<script\b([^>]*)>/i', function (array $match) use ($category): string {
            $attributes = (string) preg_replace('/\s(type)\s*=\s*("|\')(text\/javascript|application\/javascript|module)?\2/i', '', $match[1]);
            $attributes = (string) preg_replace('/\ssrc\s*=/i', ' data-src=', $attributes);

            return '<script type="text/plain" data-cms-consent="'.$category.'"'.$attributes.'>';
        }, $custom['code']);
    }
}
