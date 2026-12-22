<?php

declare(strict_types=1);

namespace App\Core\Http;

use Illuminate\Http\Request;

/**
 * Whether a form came from the site itself. The public pages have no
 * session, so no CSRF token either: the browser says where it comes from.
 */
final class SameOrigin
{
    public static function passes(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');

        if ($site !== null) {
            return in_array($site, ['same-origin', 'none'], true);
        }

        $origin = $request->headers->get('Origin');

        return $origin === null || $origin === $request->getSchemeAndHttpHost();
    }
}
