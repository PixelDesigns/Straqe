<?php

declare(strict_types=1);

use App\Core\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

test('the dashboard opens for a logged-in user', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/admin')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard'));
});

test('the profile can be updated', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch('/admin/account/profile', ['name' => 'Teszt Őrs', 'email' => 'ORS@example.com'])
        ->assertSessionHasErrors('current_password');
    expect($user->refresh()->email)->not->toBe('ors@example.com');

    $this->patch('/admin/account/profile', ['name' => 'Teszt Őrs', 'email' => 'ORS@example.com', 'current_password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/admin/account/profile');

    expect($user->refresh())->name->toBe('Teszt Őrs')->email->toBe('ors@example.com');
});

test('the e-mail address must be unique', function (): void {
    User::factory()->create(['email' => 'foglalt@example.com']);

    $this->actingAs(User::factory()->create())
        ->patch('/admin/account/profile', ['name' => 'Teszt', 'email' => 'foglalt@example.com'])
        ->assertSessionHasErrors(['email' => 'Ez a(z) e-mail-cím már foglalt.']);
});

test('the security page asks for the password first', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin/account/security')->assertRedirect('/admin/user/confirm-password');

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get('/admin/account/security')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('account/Security')
            ->where('twoFactorEnabled', false));
});

test('changing the password needs the current one and at least 12 characters', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->put('/admin/account/password', [
        'current_password' => 'rossz', 'password' => 'uj-hosszu-jelszo', 'password_confirmation' => 'uj-hosszu-jelszo',
    ])->assertSessionHasErrors('current_password');

    $this->put('/admin/account/password', [
        'current_password' => 'password', 'password' => 'rovid', 'password_confirmation' => 'rovid',
    ])->assertSessionHasErrors('password');

    $this->put('/admin/account/password', [
        'current_password' => 'password', 'password' => 'uj-hosszu-jelszo', 'password_confirmation' => 'uj-hosszu-jelszo',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('uj-hosszu-jelszo', $user->refresh()->password))->toBeTrue();
});
