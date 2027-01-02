<?php

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

/**
 * Whoever has just installed the site does not type the new password again
 * (D-161). The session cannot carry them over: it moves from files to the
 * database at that moment. So their browser gets a random word in a cookie
 * (encrypted, out of reach of scripts, never in an address), and the site
 * keeps its hash in a file: good once, for a few minutes.
 */
final readonly class FirstLogin
{
    public const string COOKIE = 'cms_first_login';

    private const int MINUTES = 5;

    public function __construct(private string $file) {}

    public function cookieFor(User $user, bool $secure): HttpCookie
    {
        $word = Str::random(64);
        File::ensureDirectoryExists(dirname($this->file));
        File::put($this->file, json_encode([
            'hash' => hash('sha256', $word),
            'user' => $user->id,
            'until' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ], JSON_THROW_ON_ERROR), true);
        @chmod($this->file, 0600);

        return Cookie::make(self::COOKIE, $word, self::MINUTES, '/', secure: $secure, httpOnly: true, sameSite: 'strict');
    }

    /** The user of the cookie. It is spent by the first try, good or bad. */
    public function take(Request $request): ?User
    {
        $word = $request->cookie(self::COOKIE);

        if (! is_string($word) || ! is_file($this->file)) {
            return null;
        }

        $kept = json_decode((string) File::get($this->file), true);
        File::delete($this->file);

        if (! is_array($kept) || $kept['until'] < now()->getTimestamp() || ! hash_equals(Value::string($kept['hash']), hash('sha256', $word))) {
            return null;
        }

        return User::query()->whereKey($kept['user'])->first();
    }
}
