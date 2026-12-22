<?php

declare(strict_types=1);

namespace App\Core\Listeners;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Notifications\NewDeviceLogin;
use App\Core\Settings\Settings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

final readonly class RecordAuthenticationActivity
{
    private const int DEVICE_COOKIE_MINUTES = 60 * 24 * 365;

    public function __construct(private ActivityLogger $log, private Settings $settings) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, [self::class, 'onLogin']);
        $events->listen(Logout::class, [self::class, 'onLogout']);
        $events->listen(Failed::class, [self::class, 'onFailed']);
        $events->listen(Lockout::class, [self::class, 'onLockout']);
        $events->listen(PasswordReset::class, [self::class, 'onPasswordReset']);
        $events->listen(TwoFactorAuthenticationConfirmed::class, [self::class, 'onTwoFactorConfirmed']);
        $events->listen(TwoFactorAuthenticationDisabled::class, [self::class, 'onTwoFactorDisabled']);
        $events->listen(TwoFactorAuthenticationFailed::class, [self::class, 'onTwoFactorFailed']);
    }

    public function onLogin(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $this->log->log('auth.login', user: $user);
        $this->noticeNewDevice($user);

        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->log->log('auth.logout', user: $event->user);
        }
    }

    public function onFailed(Failed $event): void
    {
        $this->log->log('auth.failed', meta: ['email' => $this->email($event->credentials['email'] ?? null)]);
    }

    public function onLockout(Lockout $event): void
    {
        $this->log->log('auth.lockout', meta: ['email' => $this->email($event->request->input('email'))]);
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->log->log('auth.password_reset', user: $event->user);
        }
    }

    public function onTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->log->log('auth.two_factor_enabled', user: $event->user instanceof User ? $event->user : null);
    }

    public function onTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->log->log('auth.two_factor_disabled', user: $event->user instanceof User ? $event->user : null);
    }

    public function onTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->log->log('auth.two_factor_failed', user: $event->user instanceof User ? $event->user : null);
    }

    /** A device is known when it carries the encrypted cookie of an earlier login. */
    private function noticeNewDevice(User $user): void
    {
        $name = 'cms_device_'.$user->id;
        $known = request()->cookie($name) === (string) $user->id;

        Cookie::queue($name, (string) $user->id, self::DEVICE_COOKIE_MINUTES);

        if ($known || $user->last_login_at === null) {
            return;
        }

        $user->notify(new NewDeviceLogin(
            time: now($this->settings->string('site.timezone'))->format('Y-m-d H:i'),
            ip: (string) request()->ip(),
            device: Str::limit((string) request()->userAgent(), 150),
            securityUrl: route('security.edit'),
        ));
    }

    private function email(mixed $value): string
    {
        // Never the whole address (or a password typed into the wrong field): its first letter and its domain tell enough.
        $text = is_string($value) ? trim($value) : '';
        $at = strrpos($text, '@');

        return $text === '' ? '' : ($at === false ? '***' : mb_substr($text, 0, 1).'***'.Str::limit(substr($text, $at), 100, ''));
    }
}
