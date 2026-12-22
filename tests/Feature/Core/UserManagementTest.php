<?php

declare(strict_types=1);

use App\Core\Models\ActivityLogEntry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Notifications\UserInvitation;
use App\Core\Users\UserService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

function roleId(string $key): int
{
    return Role::query()->where('key', $key)->sole()->id;
}

test('an invited user sets a password and gets in', function (): void {
    Notification::fake();
    $this->actingAs(User::factory()->admin()->create())
        ->post('/admin/users', ['name' => 'Új Kolléga', 'email' => 'UJ@example.com', 'role_id' => roleId(Role::EDITOR)])
        ->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'uj@example.com')->sole();
    expect($user->status)->toBe(UserStatus::Invited);
    Notification::assertSentTo($user, UserInvitation::class);

    $this->post('/admin/logout');
    $url = app(UserService::class)->invitationUrl($user);
    $this->get($url)->assertOk();
    $this->post($url, ['name' => 'Új Kolléga', 'password' => 'egy-hosszu-jelszo', 'password_confirmation' => 'egy-hosszu-jelszo'])
        ->assertRedirect('/admin');

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->status)->toBe(UserStatus::Active);

    // The link works only once.
    $this->post('/admin/logout');
    $this->get($url)->assertRedirect('/admin/login');
    $this->post($url, ['name' => 'Támadó', 'password' => 'masik-hosszu-jelszo', 'password_confirmation' => 'masik-hosszu-jelszo']);
    expect($user->refresh()->name)->toBe('Új Kolléga');
});

test('an invitation link cannot be forged or used after a week', function (): void {
    $user = User::factory()->invited()->create();
    $url = app(UserService::class)->invitationUrl($user);

    $this->get("/admin/invitation/{$user->id}")->assertForbidden();
    $this->get($url.'0')->assertForbidden();

    $this->travel(8)->days();
    $this->get($url)->assertForbidden();
});

test('an administrator cannot touch or create developers', function (): void {
    $developer = User::factory()->developer()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->post('/admin/users', ['name' => 'X', 'email' => 'x@example.com', 'role_id' => roleId(Role::DEVELOPER)])
        ->assertSessionHasErrors('role_id');
    $this->put("/admin/users/{$developer->id}", ['name' => 'X', 'email' => 'x@example.com', 'role_id' => roleId(Role::EDITOR)])
        ->assertForbidden();
    $this->post("/admin/users/{$developer->id}/disable")->assertForbidden();
    $this->post("/admin/users/{$developer->id}/reset-two-factor")->assertForbidden();
    $this->delete("/admin/users/{$developer->id}")->assertForbidden();
});

test('nobody can give away more rights than they have', function (): void {
    $custom = new Role(['name' => 'Toborzó', 'capabilities' => ['users.view', 'users.invite', 'users.edit'], 'requires_two_factor' => false]);
    $custom->key = 'toborzo';
    $custom->save();
    $admin = User::factory()->admin()->create();

    $this->actingAs(User::factory()->role('toborzo')->create());

    $this->post('/admin/users', ['name' => 'X', 'email' => 'x@example.com', 'role_id' => roleId(Role::ADMIN)])
        ->assertSessionHasErrors('role_id');
    $this->post("/admin/users/{$admin->id}/disable")->assertForbidden();
});

test('users cannot lock themselves out', function (): void {
    $user = User::factory()->developer()->create();
    $this->actingAs($user);

    $this->post("/admin/users/{$user->id}/disable")->assertForbidden();
    $this->delete("/admin/users/{$user->id}")->assertForbidden();
});

test('the last active developer stays', function (): void {
    $last = User::factory()->developer()->create();

    expect(fn () => app(UserService::class)->delete($last))->toThrow(ValidationException::class);
    expect(fn () => app(UserService::class)->disable($last))->toThrow(ValidationException::class);
    expect(fn () => app(UserService::class)->update($last, 'X', 'x@example.com', Role::query()->where('key', Role::EDITOR)->sole()))
        ->toThrow(ValidationException::class);

    User::factory()->developer()->create();
    app(UserService::class)->delete($last);
    expect(User::query()->whereKey($last->id)->exists())->toBeFalse();
});

test('a user can be edited, disabled, enabled and deleted, all logged', function (): void {
    $user = User::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->put("/admin/users/{$user->id}", ['name' => 'Új Név', 'email' => $user->email, 'role_id' => roleId(Role::ADMIN)])->assertSessionHasNoErrors();
    expect($user->refresh())->name->toBe('Új Név')->role_id->toBe(roleId(Role::ADMIN));

    $this->post("/admin/users/{$user->id}/disable");
    expect($user->refresh()->status)->toBe(UserStatus::Disabled);
    $this->post("/admin/users/{$user->id}/enable");
    expect($user->refresh()->status)->toBe(UserStatus::Active);
    $this->delete("/admin/users/{$user->id}");

    expect(User::query()->whereKey($user->id)->exists())->toBeFalse()
        ->and(ActivityLogEntry::query()->where('action', 'like', 'user.%')->orderBy('id')->pluck('action')->all())
        ->toBe(['user.updated', 'user.disabled', 'user.enabled', 'user.deleted']);
});

test('the two-factor reset makes the user set it up again', function (): void {
    $user = User::factory()->admin()->create();

    $this->actingAs(User::factory()->developer()->create())->post("/admin/users/{$user->id}/reset-two-factor");

    expect($user->refresh()->mustSetUpTwoFactor())->toBeTrue();
});

test('the list can be searched, and wildcards are taken literally', function (): void {
    User::factory()->create(['name' => 'Kovács Ödön']);
    $this->actingAs(User::factory()->developer()->create(['name' => 'Fejlesztő']));

    expect($this->get('/admin/users?search=kovács')->inertiaProps('users.total'))->toBe(1)
        ->and($this->get('/admin/users?search=%25')->inertiaProps('users.total'))->toBe(0);
});
