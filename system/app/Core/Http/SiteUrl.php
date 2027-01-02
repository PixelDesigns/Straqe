<?php

declare(strict_types=1);

namespace App\Core\Http;

/**
 * A full address on the site, for what leaves the page: letters, calendars,
 * the API. Made of APP_URL and never of the request: its host comes from the
 * sender, who could have a secret link of a letter point to their own server.
 */
final class SiteUrl
{
    public static function to(string $path): string
    {
        return preg_match('#^https?://#i', $path) === 1 ? $path : rtrim(config()->string('app.url'), '/').'/'.ltrim($path, '/');
    }
}
