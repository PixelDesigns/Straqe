<?php

declare(strict_types=1);

namespace App\Core\System;

/** The cells of a file that is opened in a spreadsheet program. */
final class Csv
{
    /** A text that would be a formula gets an apostrophe. A number or a phone number is left alone. */
    public static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 && preg_match('/^[+-]?[\d .,()\/-]+$/', $value) !== 1 ? "'".$value : $value;
    }

    /** The same text without it, when such a file comes back. */
    public static function plain(string $value): string
    {
        return preg_match('/^\'[=+\-@\t\r]/', $value) === 1 ? substr($value, 1) : $value;
    }
}
