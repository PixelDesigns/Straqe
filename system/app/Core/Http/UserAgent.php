<?php

declare(strict_types=1);

namespace App\Core\Http;

/**
 * The browser and the system behind a User-Agent header (D-166), as far as
 * it tells: enough to choose what to show. An iPad says it is a Mac; the
 * page asks it (rendering/partials/tablet.blade.php) and it says "ipad" in a cookie.
 */
final readonly class UserAgent
{
    public const array BROWSERS = ['chrome', 'safari', 'firefox', 'edge', 'opera', 'samsung', 'other'];

    public const array SYSTEMS = [
        'desktop.windows', 'desktop.macos', 'desktop.linux', 'desktop.chromeos',
        'mobile.ios', 'mobile.android', 'mobile.other',
        'tablet.ipados', 'tablet.android', 'tablet.other',
    ];

    /** In this order: Edge, Opera and the others say "Chrome" too, and Chrome says "Safari". */
    private const array MARKS = [
        'edge' => '/\b(?:Edg|EdgA|EdgiOS|Edge)\/(\d+)/',
        'opera' => '/\b(?:OPR|Opera|OPT|OPiOS)\/(\d+)/',
        'samsung' => '/\bSamsungBrowser\/(\d+)/',
        'firefox' => '/\b(?:Firefox|FxiOS)\/(\d+)/',
        'chrome' => '/\b(?:Chrome|CriOS|Chromium)\/(\d+)/',
        'safari' => '/\bVersion\/(\d+)[\d.]*(?: Mobile\/\S+)? Safari\//',
    ];

    public string $browser;

    /** The main version, 0 where it is not told. */
    public int $version;

    /** One of SYSTEMS, or '' for a robot or the like. */
    public string $system;

    public function __construct(string $header, bool $isTablet = false)
    {
        $browser = 'other';
        $version = 0;

        foreach (self::MARKS as $name => $mark) {
            if (preg_match($mark, $header, $match) === 1) {
                [$browser, $version] = [$name, (int) $match[1]];

                break;
            }
        }

        $this->browser = $browser;
        $this->version = $version;
        $this->system = self::system($header, $isTablet);
    }

    /** Whether it may be an iPad that says it is a Mac: only asking it tells. */
    public function maybeTablet(): bool
    {
        return $this->system === 'desktop.macos' && $this->browser === 'safari';
    }

    private static function system(string $header, bool $isTablet): string
    {
        $isMobile = str_contains($header, 'Mobile');

        return match (true) {
            str_contains($header, 'iPad') => 'tablet.ipados',
            str_contains($header, 'iPhone'), str_contains($header, 'iPod') => 'mobile.ios',
            str_contains($header, 'Android') => $isMobile ? 'mobile.android' : 'tablet.android',
            str_contains($header, 'CrOS') => 'desktop.chromeos',
            str_contains($header, 'Windows Phone') => 'mobile.other',
            str_contains($header, 'Windows') => 'desktop.windows',
            str_contains($header, 'Macintosh') => $isTablet ? 'tablet.ipados' : 'desktop.macos',
            str_contains($header, 'Tablet') => 'tablet.other',
            $isMobile => 'mobile.other',
            str_contains($header, 'Linux'), str_contains($header, 'X11') => 'desktop.linux',
            default => '',
        };
    }
}
