<?php

declare(strict_types=1);

namespace App\Core\Access;

use App\Core\Models\User;
use App\Core\System\Value;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;

/**
 * Who reads a public page (D-166): a user of the admin, or an account a
 * module knows (a customer of the shop). The public pages have no session;
 * this only reads the one of the admin, and never writes or prolongs it.
 */
final class SignedIn
{
    /** @var array<string, Closure(Request): bool> */
    private array $accounts = [];

    /** @var array<string, Closure(Request): ?Person> */
    private array $people = [];

    /** @var array<string, Closure(): string> */
    private array $doors = [];

    /**
     * @param  string  $kind  stands beside the roles in a condition ("customer")
     * @param  Closure(Request): bool  $isSignedIn
     * @param  (Closure(Request): ?Person)|null  $who
     * @param  (Closure(): string)|null  $door  the address of the page where they sign in
     */
    public function register(string $kind, Closure $isSignedIn, ?Closure $who = null, ?Closure $door = null): void
    {
        $this->accounts[$kind] = $isSignedIn;

        if ($who !== null) {
            $this->people[$kind] = $who;
        }

        if ($door !== null) {
            $this->doors[$kind] = $door;
        }
    }

    /** @return list<Person> who the visitor is, by each account they are signed in with; the user of the admin first */
    public function people(Request $request): array
    {
        $user = $this->user($request);

        return array_values(array_filter([
            $user === null ? null : new Person('user', (string) $user->id, $user->name, $user->email),
            ...array_map(fn (Closure $who): ?Person => $who($request), array_values($this->people)),
        ]));
    }

    /** Where a visitor can sign in, or null when no module has accounts. */
    public function door(): ?string
    {
        $door = array_first($this->doors);

        return $door === null ? null : $door();
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_keys($this->accounts);
    }

    /** @return list<string> the kinds of account the visitor is signed in with */
    public function accounts(Request $request): array
    {
        return array_keys(array_filter($this->accounts, fn (Closure $isSignedIn): bool => $isSignedIn($request)));
    }

    public function user(Request $request): ?User
    {
        // Under the admin (a preview) the session is open already.
        $user = $request->hasSession() ? $request->user() : $this->fromCookie($request);

        // Somebody the admin itself would not let in yet is nobody here.
        return $user instanceof User && $user->isActive() && ! $user->mustSetUpTwoFactor() ? $user : null;
    }

    private function fromCookie(Request $request): ?User
    {
        $name = config()->string('session.cookie');
        $cookie = $request->cookies->get($name);

        if (! is_string($cookie) || $cookie === '') {
            return null;
        }

        try {
            $id = CookieValuePrefix::validate($name, Value::string(Crypt::decrypt($cookie, false)), Crypt::getAllKeys());
        } catch (DecryptException) {
            return null;
        }

        if (! is_string($id) || preg_match('/^[A-Za-z0-9]{40}$/', $id) !== 1) {
            return null;
        }

        // Read straight from where the sessions are kept: opening one could make a new one.
        /** @var Session $sessions */
        $sessions = app(SessionManager::class)->driver();
        $data = Value::array(json_decode((string) $sessions->getHandler()->read($id), true));
        $key = $data[Auth::guard('web')->getName()] ?? null;
        $user = is_int($key) || is_string($key) ? User::query()->whereKey($key)->first() : null;
        $hash = $data['password_hash_web'] ?? null;

        // A new password ends the older sessions (AuthenticateSession): here too.
        return $user === null || (is_string($hash) && ! self::isHashOf($hash, $user)) ? null : $user;
    }

    private static function isHashOf(string $hash, User $user): bool
    {
        $guard = Auth::guard('web');

        return hash_equals($user->getAuthPassword(), $hash)
            || hash_equals($guard->hashPasswordForCookie($user->getAuthPassword()), $hash);
    }
}
