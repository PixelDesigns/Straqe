<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Core\System\Value;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * A password protected entry opens with its password; the visitor keeps a
 * cookie for it. No session is needed: the cookie holds a signature of the
 * entry and its password hash, so a new password locks everybody out again.
 */
final readonly class EntryPassword
{
    public function isLocked(Entry $entry, Request $request): bool
    {
        if (! is_string($entry->password) || $entry->password === '') {
            return false;
        }

        $cookie = $request->cookies->get(self::name($entry));

        return ! is_string($cookie) || ! hash_equals(self::signature($entry), $cookie);
    }

    public function cookie(Entry $entry): Cookie
    {
        return Cookie::create(self::name($entry), self::signature($entry), now()->addDays(10), app(PublicUrls::class)->entry($entry) ?? '/', null, null, true, false, Cookie::SAMESITE_LAX);
    }

    private static function name(Entry $entry): string
    {
        return 'cms_entry_'.$entry->id;
    }

    private static function signature(Entry $entry): string
    {
        return hash_hmac('sha256', $entry->id.'|'.$entry->password, Value::string(config('app.key')));
    }
}
