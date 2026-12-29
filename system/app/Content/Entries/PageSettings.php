<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Conditions\Conditions;

/**
 * The settings of a page itself (D-166), beside its content and SEO data:
 *
 *  - conditions, otherwise: who sees it and when; where others are sent
 *    ('' : "not found"),
 *  - header, footer: false leaves the site's one off,
 *  - background: a color,
 *  - onepage: the dots at the side that lead through its sections,
 *  - code: its own scripts and CSS.
 *
 * Only what differs from the usual is kept. A template of the builder may
 * have the look of these too, for every page it draws.
 */
final class PageSettings
{
    public const array RUNS = ['marketing', 'statistics', 'necessary'];

    public const array NAV_LOOKS = ['dots', 'lines', 'numbers', 'names'];

    /** A color, also from the design's variables: nothing that could end the rule it goes into. */
    private const string COLOR = '/^(?:#[0-9a-f]{3,8}|[a-z]{3,24}|var\(--[a-z0-9_-]{1,60}\)|(?:rgb|hsl|oklch|oklab|lab|lch)a?\([0-9a-z.,%\/ +-]{1,60}\))$/i';

    private const int CODE = 50_000;

    /** @return array<string, mixed> */
    public static function clean(mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $clean = [];
        $conditions = Conditions::clean($input['conditions'] ?? null);

        if ($conditions !== []) {
            $clean['conditions'] = $conditions;
            $otherwise = is_string($input['otherwise'] ?? null) ? trim($input['otherwise']) : '';

            // A path of the site ("//" would be another one) or a whole address.
            if (preg_match('#^(?:/(?![/\\\\])[^\s\\\\]{0,900}|https?://[^\s\\\\]{1,900})$#', $otherwise) === 1) {
                $clean['otherwise'] = $otherwise;
            }
        }

        foreach (['header', 'footer'] as $part) {
            if (($input[$part] ?? true) === false) {
                $clean[$part] = false;
            }
        }

        if (($background = self::color($input['background'] ?? null)) !== '') {
            $clean['background'] = $background;
        }

        // The dark mode (D-174): a page may stay light or dark whatever the visitor chose.
        if (in_array($input['theme'] ?? null, ['light', 'dark'], true)) {
            $clean['theme'] = $input['theme'];
        }

        if (is_array($input['onepage'] ?? null)) {
            $clean['onepage'] = self::onePage($input['onepage']);
        }

        if (is_array($input['code'] ?? null) && ($code = self::code($input['code'])) !== []) {
            $clean['code'] = $code;
        }

        return $clean;
    }

    /**
     * What a template gives, with what the page itself says over it. The
     * code of both runs, so it is not merged here.
     *
     * @param  array<string, mixed>  $template
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    public static function over(array $template, array $page): array
    {
        unset($template['conditions'], $template['otherwise'], $template['code']);

        return [...$template, ...$page];
    }

    /**
     * @param  array<mixed>  $input
     * @return array{side: string, look: string, tips: bool, snap: bool, color?: string, active?: string}
     */
    private static function onePage(array $input): array
    {
        return array_filter([
            'side' => ($input['side'] ?? null) === 'left' ? 'left' : 'right',
            'look' => in_array($input['look'] ?? null, self::NAV_LOOKS, true) ? $input['look'] : 'dots',
            'tips' => ($input['tips'] ?? true) !== false,
            'snap' => ($input['snap'] ?? false) === true,
            'color' => self::color($input['color'] ?? null),
            'active' => self::color($input['active'] ?? null),
        ], fn (string|bool $value): bool => $value !== '');
    }

    /**
     * @param  array<mixed>  $input
     * @return array<string, string>
     */
    private static function code(array $input): array
    {
        $code = [];

        foreach (['head', 'body', 'end', 'css'] as $place) {
            $text = is_string($input[$place] ?? null) ? trim(str_replace("\r\n", "\n", $input[$place])) : '';

            if ($text !== '' && strlen($text) <= self::CODE) {
                // Nothing in the CSS may end the style tag it stands in.
                $code[$place] = $place === 'css' ? str_ireplace('</style', '<\/style', $text) : $text;
            }
        }

        // Without scripts there is nothing to wait for consent.
        return array_diff_key($code, ['css' => true]) === [] ? $code : [...$code, 'run' => in_array($input['run'] ?? null, self::RUNS, true) ? (string) $input['run'] : self::RUNS[0]];
    }

    private static function color(mixed $value): string
    {
        return is_string($value) && preg_match(self::COLOR, trim($value)) === 1 ? trim($value) : '';
    }
}
