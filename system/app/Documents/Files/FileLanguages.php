<?php

declare(strict_types=1);

namespace App\Documents\Files;

use App\Content\Locales;

/** The languages a file can be in: more than those of the site. */
final class FileLanguages
{
    /** One file with several languages in it. */
    public const string MANY = 'mul';

    private const array OTHERS = [
        'bg' => 'Български', 'bs' => 'Bosanski', 'da' => 'Dansk', 'el' => 'Ελληνικά', 'et' => 'Eesti', 'fi' => 'Suomi', 'ga' => 'Gaeilge',
        'lt' => 'Lietuvių', 'lv' => 'Latviešu', 'mk' => 'Македонски', 'mt' => 'Malti', 'nl' => 'Nederlands', 'no' => 'Norsk', 'pt' => 'Português',
        'ru' => 'Русский', 'sq' => 'Shqip', 'sv' => 'Svenska', 'tr' => 'Türkçe', 'ar' => 'العربية', 'he' => 'עברית', 'ja' => '日本語', 'ko' => '한국어', 'zh' => '中文',
    ];

    public static function has(string $code): bool
    {
        return $code === self::MANY || isset(Locales::NATIVE[$code]) || isset(self::OTHERS[$code]);
    }

    /** In its own words: "Deutsch". */
    public static function name(string $code): string
    {
        return $code === self::MANY ? (string) __('documents_public.many_languages') : (Locales::NATIVE[$code] ?? self::OTHERS[$code] ?? strtoupper($code));
    }

    /**
     * @param  list<string>  $first  the site's own
     * @return list<array{code: string, name: string}>
     */
    public static function options(array $first): array
    {
        $codes = array_values(array_unique([...array_filter($first, self::has(...)), self::MANY, ...array_keys(Locales::NATIVE), ...array_keys(self::OTHERS)]));

        return array_map(fn (string $code): array => ['code' => $code, 'name' => self::name($code)], $codes);
    }
}
