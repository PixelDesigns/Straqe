<?php

declare(strict_types=1);

namespace App\Rendering\Consent;

/**
 * The measuring services with a field of their own beside Google's and
 * Meta's (D-202): each waits for its own kind of consent, and the cookie
 * list knows what it keeps. Their scripts are in tracking-services.
 */
final class Trackers
{
    /**
     * "categories": what it may be counted as, the first by default. An
     * advertising service is never statistics. "recorder": it films the
     * page, so it is kept away from the pages of the modules (the checkout,
     * the account), where the visitor's own data stands.
     *
     * @var array<string, array{name: string, pattern: string, categories: non-empty-list<string>, cookies: string, prefixes: list<string>, recorder: bool}>
     */
    public const array ALL = [
        'clarity' => ['name' => 'Microsoft Clarity', 'pattern' => '/^[a-z0-9]{6,20}$/', 'categories' => ['statistics', 'marketing'], 'cookies' => '_clck, _clsk', 'prefixes' => ['_clck', '_clsk'], 'recorder' => true],
        // A number: the code of an older Hotjar account; else the tag of Contentsquare, which took Hotjar over.
        'hotjar' => ['name' => 'Hotjar / Contentsquare', 'pattern' => '/^(\d{5,9}|[a-z0-9]{10,20})$/', 'categories' => ['statistics', 'marketing'], 'cookies' => '_hj*, _cs_*', 'prefixes' => ['_hj', '_cs_'], 'recorder' => true],
        'tiktok' => ['name' => 'TikTok Pixel', 'pattern' => '/^[A-Z0-9]{15,25}$/', 'categories' => ['marketing'], 'cookies' => '_ttp, ttcsid*, ttclid', 'prefixes' => ['_ttp', 'ttcsid', 'ttclid'], 'recorder' => false],
        'linkedin' => ['name' => 'LinkedIn Insight Tag', 'pattern' => '/^\d{4,10}$/', 'categories' => ['marketing'], 'cookies' => 'li_fat_id, li_giant, bcookie, li_sugr, lidc, UserMatchHistory', 'prefixes' => ['li_fat_id', 'li_giant'], 'recorder' => false],
    ];

    /**
     * What the site has set, cleaned.
     *
     * @return array<string, array{id: string, category: string}>
     */
    public static function from(mixed $saved): array
    {
        $services = [];

        foreach (self::ALL as $key => $service) {
            $mine = is_array($saved) && is_array($saved[$key] ?? null) ? $saved[$key] : [];
            $id = is_string($mine['id'] ?? null) ? trim($mine['id']) : '';

            if ($id !== '' && preg_match($service['pattern'], $id) === 1) {
                $services[$key] = ['id' => $id, 'category' => in_array($mine['category'] ?? null, $service['categories'], true) ? (string) $mine['category'] : $service['categories'][0]];
            }
        }

        return $services;
    }
}
