<?php

declare(strict_types=1);

namespace App\Core\System;

/** A text file that a Hungarian Excel saved as "CSV" is in Windows-1250, which mbstring does not know. */
final class CentralEuropeanText
{
    /** As UTF-8; a text that already is stays as it was. */
    public static function toUtf8(string $text): string
    {
        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        $converted = function_exists('iconv') ? @iconv('CP1250', 'UTF-8', $text) : false;

        // The Hungarian letters are at the same place in Latin-2.
        return $converted === false ? (string) mb_convert_encoding($text, 'UTF-8', 'ISO-8859-2') : $converted;
    }
}
