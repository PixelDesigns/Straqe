<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Core\Settings\Settings;

/** What the share element shares: the page's full address and title, URL-encoded for its links. */
final class ShareTarget
{
    /**
     * @param  string|null  $path  the page's public path ("/en/about-us"); null when it has none
     * @return array{url: string, title: string}
     */
    public static function of(?string $path, ?string $title): array
    {
        $title = $title !== null && $title !== '' ? $title : app(Settings::class)->string('site.name');

        return [
            'url' => $path === null ? '' : rawurlencode(rtrim(config()->string('app.url'), '/').$path),
            'title' => rawurlencode($title),
        ];
    }
}
