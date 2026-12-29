<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * The logos of the logo element for certain pages (D-144): one element in
 * the header, and a list of which page, which pages under it or which
 * content types show another logo. The same as builder/logos.ts.
 */
final class Logos
{
    private const string ID = '/^[0-9a-hjkmnp-tv-z]{26}$/';

    private const int MAX_RULES = 200;

    private const int MAX_PAGES = 200;

    /**
     * Keeps only well-formed ones: a picture, and somewhere to show it.
     *
     * @return list<array{image: string, scrolled: string, dark: string, alt: string, url: string, pages: list<string>, below: bool, types: list<string>}>
     */
    public static function clean(mixed $rules): array
    {
        $clean = [];

        foreach (array_slice(is_array($rules) ? array_values($rules) : [], 0, self::MAX_RULES) as $rule) {
            if (! is_array($rule) || ! self::isId($rule['image'] ?? null)) {
                continue;
            }

            $clean[] = [
                'image' => $rule['image'],
                'scrolled' => self::isId($rule['scrolled'] ?? null) ? $rule['scrolled'] : '',
                'dark' => self::isId($rule['dark'] ?? null) ? $rule['dark'] : '',
                'alt' => is_string($rule['alt'] ?? null) ? mb_substr(trim($rule['alt']), 0, 200) : '',
                'url' => is_string($rule['url'] ?? null) ? mb_substr(trim($rule['url']), 0, 2000) : '',
                'pages' => array_slice(array_values(array_unique(array_filter(is_array($rule['pages'] ?? null) ? $rule['pages'] : [], self::isId(...)))), 0, self::MAX_PAGES),
                'below' => ($rule['below'] ?? false) === true,
                'types' => array_values(array_unique(array_filter(is_array($rule['types'] ?? null) ? $rule['types'] : [], fn (mixed $type): bool => is_string($type) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $type) === 1))),
            ];
        }

        return $clean;
    }

    /**
     * The one for the page shown: named itself, then under the nearest page
     * named, then by its content type.
     *
     * @return array{image: string, scrolled: string, dark: string, alt: string, url: string, pages: list<string>, below: bool, types: list<string>}|null
     */
    public static function pick(mixed $rules, ShownPage $page): ?array
    {
        $clean = self::clean($rules);

        foreach ($clean as $rule) {
            if (array_intersect($rule['pages'], $page->ids) !== []) {
                return $rule;
            }
        }

        foreach ($page->above as $ids) {
            foreach ($clean as $rule) {
                if ($rule['below'] && array_intersect($rule['pages'], $ids) !== []) {
                    return $rule;
                }
            }
        }

        foreach ($clean as $rule) {
            if (in_array($page->type, $rule['types'], true)) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * The files they use, for the media the page loads.
     *
     * @return list<string>
     */
    public static function mediaIds(mixed $rules): array
    {
        return array_values(array_filter(array_merge([], ...array_map(fn (array $rule): array => [$rule['image'], $rule['scrolled'], $rule['dark']], self::clean($rules)))));
    }

    /** @phpstan-assert-if-true string $id */
    private static function isId(mixed $id): bool
    {
        return is_string($id) && preg_match(self::ID, $id) === 1;
    }
}
