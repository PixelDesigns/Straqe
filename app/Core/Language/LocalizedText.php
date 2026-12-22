<?php

declare(strict_types=1);

namespace App\Core\Language;

/**
 * A text of a definition file (a content type's label, an element's default):
 * one text for everybody, or one by language: {"hu": "Oldal", "en": "Page"}.
 * A language it is not in gets the English one, then the first. The browser's
 * half is in resources/js/builder/localized.ts.
 */
final class LocalizedText
{
    /** @return string|null null when it is not a text at all */
    public static function of(mixed $text, ?string $locale = null): ?string
    {
        if (is_array($text)) {
            $text = $text[$locale ?? app()->getLocale()] ?? $text['en'] ?? reset($text);
        }

        return is_string($text) ? $text : null;
    }

    /** Something to read in every language it names. */
    public static function isValid(mixed $text): bool
    {
        if (! is_array($text)) {
            return is_string($text) && trim($text) !== '';
        }

        return $text !== [] && array_all($text, fn (mixed $value, int|string $locale): bool => is_string($locale)
            && preg_match('/^[a-z]{2}$/', $locale) === 1 && is_string($value) && trim($value) !== '');
    }
}
