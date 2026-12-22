<?php

declare(strict_types=1);

namespace App\Core\Http;

use Illuminate\Http\Request;

/** Who a limit counts as one visitor: an IPv6 customer has a whole /64 to change addresses in. */
final class ClientIp
{
    public static function key(Request $request): string
    {
        $ip = (string) $request->ip();
        $packed = str_contains($ip, ':') ? @inet_pton($ip) : false;

        return $packed === false || strlen($packed) !== 16 || str_starts_with($packed, str_repeat("\0", 10)."\xff\xff") ? $ip : inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
