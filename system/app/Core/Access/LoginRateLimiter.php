<?php

declare(strict_types=1);

namespace App\Core\Access;

use App\Core\Http\ClientIp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

/**
 * Failed logins are counted three ways: five lock the account for the
 * visitor's address for 5 minutes; one address may not try many accounts,
 * nor many addresses the same account.
 */
class LoginRateLimiter extends FortifyLoginRateLimiter
{
    private const int LOCK_SECONDS = 300;

    private const int PER_ADDRESS = 30;

    private const int PER_ACCOUNT = 50;

    private const int ACCOUNT_SECONDS = 3600;

    public function tooManyAttempts(Request $request): bool
    {
        return $this->reached($request) !== [];
    }

    public function increment(Request $request): void
    {
        $this->limiter->hit($this->throttleKey($request), self::LOCK_SECONDS);
        $this->limiter->hit($this->addressKey($request), self::LOCK_SECONDS);
        $this->limiter->hit($this->accountKey($request), self::ACCOUNT_SECONDS);
    }

    public function availableIn(Request $request): int
    {
        return max(0, ...array_map($this->limiter->availableIn(...), $this->reached($request) ?: [$this->throttleKey($request)]));
    }

    /** A good login clears its own account only: an attacker's own one must not free the address. */
    public function clear(Request $request): void
    {
        $this->limiter->clear($this->throttleKey($request));
        $this->limiter->clear($this->accountKey($request));
    }

    /** @return list<string> the limits that are over */
    private function reached(Request $request): array
    {
        return array_keys(array_filter([
            $this->throttleKey($request) => 5,
            $this->addressKey($request) => self::PER_ADDRESS,
            $this->accountKey($request) => self::PER_ACCOUNT,
        ], fn (int $limit, string $key): bool => $this->limiter->tooManyAttempts($key, $limit), ARRAY_FILTER_USE_BOTH));
    }

    private function addressKey(Request $request): string
    {
        return 'login-address|'.ClientIp::key($request);
    }

    private function accountKey(Request $request): string
    {
        return 'login-account|'.sha1(Str::lower($request->string('email')->toString()));
    }
}
