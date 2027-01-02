<?php

declare(strict_types=1);

namespace App\Core\Providers;

use App\Core\Access\LoginRateLimiter;
use App\Core\Actions\ResetUserPassword;
use App\Core\Http\Responses\LoginResponse;
use App\Core\Http\Responses\PasswordResetLinkResponse;
use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
        $this->app->bind(FortifyLoginRateLimiter::class, LoginRateLimiter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // The link in the mail leads to the site's own address, whatever host the request named.
        ResetPassword::createUrlUsing(fn (mixed $user, string $token): string => rtrim(config()->string('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $user instanceof User ? $user->getEmailForPasswordReset() : ''], false));

        // Invited and disabled users get the same answer as a wrong password.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', $request->string('email')->toString())->first();

            // An unknown address takes as long as a known one: the time tells nothing.
            $matches = Hash::check($request->string('password')->toString(), $user instanceof User ? $user->password : self::nobody());

            return $user instanceof User && $matches && $user->isActive() ? $user : null;
        });
    }

    /** The hash of a password nobody has, with today's cost. */
    private static function nobody(): string
    {
        return Cache::rememberForever('login.nobody.'.json_encode(config('hashing.bcrypt.rounds')), fn (): string => Hash::make(Str::random(40)));
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->boolean('installed')
                ? __('install.finished')
                : $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            $account = Value::string($request->session()->get('login.id'));

            // Whoever gets here knows the password already: the codes cannot be tried for days on end.
            return [Limit::perMinute(5)->by("minute|{$account}"), Limit::perDay(50)->by("day|{$account}")];
        });

    }
}
