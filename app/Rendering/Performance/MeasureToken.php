<?php

declare(strict_types=1);

namespace App\Rendering\Performance;

/** Lets the admin's own check see how a page was made: for one address, for five minutes. */
final class MeasureToken
{
    public const string QUERY = 'cms_measure';

    private const int SECONDS = 300;

    public static function make(string $path): string
    {
        $expires = now()->getTimestamp() + self::SECONDS;

        return $expires.'.'.self::sign($path, $expires);
    }

    public static function isValid(string $path, string $token): bool
    {
        [$expires, $signature] = [...explode('.', $token, 2), ''];

        return ctype_digit($expires) && (int) $expires >= now()->getTimestamp() && hash_equals(self::sign($path, (int) $expires), $signature);
    }

    private static function sign(string $path, int $expires): string
    {
        return hash_hmac('sha256', "measure|{$path}|{$expires}", config()->string('app.key'));
    }
}
