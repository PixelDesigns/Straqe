<?php

declare(strict_types=1);

use App\Core\Models\ActivityLogEntry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Notifications\NewDeviceLogin;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkeys;
use PragmaRX\Google2FA\Google2FA;

test('guests are sent to the login page', function (string $path): void {
    $this->get($path)->assertRedirect('/admin/login');
})->with(['/admin', '/admin/account/profile', '/admin/account/security', '/admin/account/appearance']);

test('the login page is Hungarian and carries the admin path', function (): void {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('<html lang="hu"', false)
        ->assertSee('<meta name="admin-path" content="admin">', false);
});

test('a user can log in and out', function (): void {
    $user = User::factory()->create();

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/admin');
    $this->assertAuthenticatedAs($user);

    $this->post('/admin/logout');
    $this->assertGuest();
});

test('a wrong password is refused with a Hungarian message', function (): void {
    $user = User::factory()->create();

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'Hibás e-mail-cím vagy jelszó.']);
    $this->assertGuest();
});

test('five failures lock the account for a while and show up in the log', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong']);
    }

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    expect(ActivityLogEntry::query()->where('action', 'auth.failed')->count())->toBe(5)
        ->and(ActivityLogEntry::query()->where('action', 'auth.lockout')->sole()->meta)->toBe(['email' => mb_substr($user->email, 0, 1).'***'.substr($user->email, (int) strrpos($user->email, '@'))]);

    $this->travel(6)->minutes();
    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($user);
});

test('invited and disabled users cannot log in', function (string $state): void {
    $user = User::factory()->{$state}()->create();

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Hibás e-mail-cím vagy jelszó.']);
    $this->assertGuest();
})->with(['invited', 'disabled']);

test('disabling a user ends the running session', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/admin')->assertOk();

    $user->forceFill(['status' => UserStatus::Disabled])->save();

    $this->get('/admin')->assertRedirect('/admin/login');
    $this->assertGuest();
});

test('roles that need two-factor authentication cannot get past the setup', function (string $role): void {
    $user = User::factory()->role($role)->create();

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);

    foreach (['/admin', '/admin/users', '/admin/account/profile', '/admin/site/general'] as $path) {
        $this->get($path)->assertRedirect('/admin/two-factor-setup');
    }

    // The password was just typed, so it is not asked for again.
    $this->get('/admin/two-factor-setup')->assertOk();
})->with([Role::DEVELOPER, Role::ADMIN]);

test('the setup opens the admin, and cannot be undone where it is required', function (): void {
    $user = User::factory()->role(Role::ADMIN)->create();
    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);

    $this->post('/admin/user/two-factor-authentication')->assertSessionHasNoErrors();
    $secret = decrypt($user->refresh()->two_factor_secret);
    $this->post('/admin/user/confirmed-two-factor-authentication', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertSessionHasNoErrors();

    $this->get('/admin')->assertOk();
    $this->delete('/admin/user/two-factor-authentication')->assertForbidden();
    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('a login from a new device sends a notice, a known one does not', function (): void {
    Notification::fake();
    $user = User::factory()->create(['last_login_at' => now()->subDay()]);
    $login = ['email' => $user->email, 'password' => 'password'];

    $response = $this->post('/admin/login', $login);
    Notification::assertSentToTimes($user, NewDeviceLogin::class, 1);
    $this->post('/admin/logout');

    $cookie = $response->getCookie("cms_device_{$user->id}");
    $this->withCookie($cookie->getName(), $cookie->getValue())->post('/admin/login', $login);
    Notification::assertSentToTimes($user, NewDeviceLogin::class, 1);
});

test('a user with two-factor authentication gets the challenge first', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/admin/two-factor-challenge');
    $this->assertGuest();
});

test('registration is not available', function (): void {
    $this->get('/admin/register')->assertNotFound();
    $this->get('/register')->assertNotFound();
});

test('a forgotten password can be reset', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    $this->post('/admin/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $this->post('/admin/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'uj-hosszu-jelszo',
            'password_confirmation' => 'uj-hosszu-jelszo',
        ])->assertSessionHasNoErrors();

        return true;
    });

    expect(Hash::check('uj-hosszu-jelszo', $user->refresh()->password))->toBeTrue();
});

test('the forgot password form does not reveal whether an account exists', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->post('/admin/forgot-password', ['email' => $user->email]);
    $knownStatus = session('status');
    session()->flush();
    $unknown = $this->post('/admin/forgot-password', ['email' => 'nincs@example.com']);

    $known->assertSessionHasNoErrors();
    $unknown->assertSessionHasNoErrors();
    expect(session('status'))->toBe($knownStatus);
});

test('letters with a reset link are limited, and the answer does not tell it', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    foreach (range(1, 7) as $try) {
        // Another browser and address each time: the limit is of the account too.
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$try}"])->post('/admin/forgot-password', ['email' => $user->email])->assertRedirect()->assertSessionHas('status', __('passwords.sent'));
        $this->travel(2)->minutes();
    }

    Notification::assertSentToTimes($user, ResetPassword::class, 5);
});

test('who is signed in can ask to stay; the page tells how long a session lasts', function (): void {
    $this->get('/admin/session/keep')->assertRedirect('/admin/login');

    $user = User::factory()->create();
    $this->actingAs($user)->get('/admin/session/keep')->assertNoContent();
    $this->get('/admin')->assertInertia(fn ($page) => $page->where('sessionMinutes', (int) config('session.lifetime')));
});

test('passkeys stay off: their library is left out of the package on purpose', function (): void {
    // composer.json "replace" keeps web-auth/webauthn-lib and what only it needs out (D-133): 16 packages
    // a release does not carry. Only the passkey routes would use them. Whoever switches the feature on
    // takes the "replace" out first; until then this test says why the login would break.
    expect(Features::enabled(Features::passkeys()))->toBeFalse()
        ->and(json_decode((string) file_get_contents(base_path('composer.json')), true)['replace'] ?? null)->toBe(['web-auth/webauthn-lib' => '*'])
        ->and(class_exists('Webauthn\\PublicKeyCredential'))->toBeFalse()
        ->and(collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_contains((string) $route->getName(), 'passkey'))->count())->toBe(0);

    // What the login does use is all there.
    expect(class_exists(Google2FA::class))->toBeTrue()
        ->and(class_exists(Passkeys::class))->toBeTrue();
});
