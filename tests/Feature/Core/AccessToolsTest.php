<?php

declare(strict_types=1);

use App\Api\ApiKey;
use App\Core\Models\ActivityLogEntry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Notifications\AccountAlert;
use App\Core\Security\AdminWatch;
use App\Core\System\DailyMaintenance;
use App\Shop\Orders\Order;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/** @return list<string> who was told of a change nobody knows */
function toldOfUnknown(): array
{
    $told = [];
    Notification::assertSentOnDemand(AccountAlert::class, function (AccountAlert $alert, array $channels, AnonymousNotifiable $to) use (&$told): bool {
        $told[] = $to->routes['mail'];

        return str_contains((string) $alert->toMail()->subject, 'Ismeretlen változás');
    });
    sort($told);

    return $told;
}

test('a change of an administrator written into the database is told at night, once', function (): void {
    $admin = User::factory()->admin()->create(['email' => 'admin@pelda.hu']);
    $editor = User::factory()->create(['email' => 'szerkeszto@pelda.hu']);
    $watch = app(AdminWatch::class);
    $watch->check();

    // What the system does itself is known.
    $admin->update(['password' => Hash::make('masik-jelszo-123')]);
    $gone = User::factory()->admin()->create();
    $gone->delete();
    Notification::fake();
    expect($watch->check())->toBe([]);

    // Around the system: a new right, another address.
    DB::table('users')->where('id', $editor->id)->update(['role_id' => Role::query()->where('key', Role::ADMIN)->value('id')]);
    DB::table('users')->where('id', $admin->id)->update(['email' => 'tamado@pelda.hu']);
    expect($watch->check())->toContain(
        ['account_unknown_new', ['email' => 'szerkeszto@pelda.hu']],
        ['account_unknown_email', ['old' => 'admin@pelda.hu', 'email' => 'tamado@pelda.hu']],
    );
    // The addresses known before, not the new ones.
    expect(toldOfUnknown())->toBe(['admin@pelda.hu'])
        ->and(ActivityLogEntry::query()->where('action', 'auth.unknown_admin')->sole()->meta)->toBe(['count' => 2]);

    Notification::fake();
    expect($watch->check())->toBe([]);
    Notification::assertNothingSent();
});

test('a password or two-step login changed in the database is noticed, a login is not', function (): void {
    $admin = User::factory()->admin()->create();
    app(AdminWatch::class)->check();
    $admin->forceFill(['last_login_at' => now()])->save();
    expect(app(AdminWatch::class)->check())->toBe([]);

    DB::table('users')->where('id', $admin->id)->update(['two_factor_confirmed_at' => null]);
    expect(app(AdminWatch::class)->check())->toHaveCount(1);
    DB::table('users')->where('id', $admin->id)->delete();
    expect(app(AdminWatch::class)->check())->toBe([['account_unknown_gone', ['email' => $admin->email]]]);
});

test('who got in through the database is told at once when setting up the login, not taken as known', function (): void {
    $admin = User::factory()->admin()->create(['email' => 'admin@pelda.hu']);
    $intruder = User::factory()->create(['email' => 'tamado@pelda.hu', 'two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
    app(AdminWatch::class)->check();
    DB::table('users')->where('id', $intruder->id)->update(['role_id' => $admin->role_id]);

    Notification::fake();
    User::query()->findOrFail($intruder->id)->forceFill(['two_factor_confirmed_at' => now()])->save();
    expect(toldOfUnknown())->toBe(['admin@pelda.hu']);

    // A right given in the admin is no intrusion.
    Notification::fake();
    User::factory()->create()->forceFill(['role_id' => $admin->role_id])->save();
    expect(app(AdminWatch::class)->check())->toBe([]);
    Notification::assertSentOnDemandTimes(AccountAlert::class, 0);
});

test('the note cannot be read or written without the key, and the nightly run looks at it', function (): void {
    $admin = User::factory()->admin()->create();
    app(AdminWatch::class)->check();
    $stored = (string) DB::table('settings')->where('key', AdminWatch::SETTING)->value('value');
    expect($stored)->not->toContain($admin->email);

    Notification::fake();
    DB::table('users')->where('id', $admin->id)->update(['password' => 'x']);
    app(DailyMaintenance::class)->run();
    expect(toldOfUnknown())->toBe([$admin->email]);
});

test('the page says why somebody cannot see something', function (): void {
    $developer = User::factory()->developer()->create();
    $editor = User::factory()->create();
    $ask = fn (User $user, string $subject): TestResponse => $this->actingAs($developer)->getJson('/admin/access/explain?'.http_build_query(['user' => $user->id, 'subject' => $subject]));

    expect($ask($editor, 'page:users.index')->assertOk()->json())
        ->allowed->toBeFalse()
        ->advice->toContain('Felhasználók megtekintése');
    expect($ask($editor, 'page:dashboard')->json('allowed'))->toBeTrue()
        ->and($ask($developer, 'right:system.update')->json('allowed'))->toBeTrue()
        ->and($ask($editor, 'right:developer.roles')->json('advice'))->toContain('szerepkörnek nem lehet megadni');

    // Asked of the same code that guards the pages: a disabled account, or one without its second step.
    $editor->forceFill(['status' => UserStatus::Disabled])->save();
    expect($ask($editor, 'page:dashboard')->json())->allowed->toBeFalse()->advice->toContain('Engedélyezd');
    $admin = User::factory()->admin()->create();
    $admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
    // Two things in the way: advice on both.
    expect($ask($admin, 'right:developer.roles')->json('advice'))->toContain('beállításon')->toContain('szerepkörnek nem lehet megadni');
    expect(implode(' ', array_column($ask($admin, 'page:users.index')->json('steps'), 'text')))->toContain('kétlépcsős');

    $ask($editor, 'page:nincs-ilyen')->assertNotFound();
    $ask($editor, 'module:shop')->assertNotFound();
});

test('the rights of the roles and the security review', function (): void {
    $developer = User::factory()->developer()->create();
    $role = Role::query()->forceCreate(['key' => 'irodavezeto', 'name' => 'Irodavezető', 'capabilities' => ['users.edit', 'users.view']]);
    $idle = User::factory()->create(['name' => 'Régi Réka']);
    $idle->forceFill(['last_login_at' => now()->subDays(200)])->save();
    [$key] = ApiKey::issue('Régi kulcs', null);
    $key->forceFill(['created_at' => now()->subDays(100)])->save();

    $page = $this->actingAs($developer)->get('/admin/access')->assertOk();
    $checks = collect($page->inertiaProps('checks'))->keyBy('key');
    expect($checks['idle_accounts'])->status->toBe('warning')->value->toBe('Régi Réka')
        ->and($checks['powerful_roles']['value'])->toContain('Irodavezető')
        ->and($checks['api_keys'])->status->toBe('warning')->value->toBe('Régi kulcs')
        ->and($checks['full_rights']['status'])->toBe('ok');

    $rights = collect($page->inertiaProps('groups'))->flatMap(fn (array $group): array => $group['items'])->keyBy('key');
    expect($rights['users.edit']['roles'])->toContain($role->id)->and($rights['users.edit']['powerful'])->toBeTrue()
        ->and($rights['users.delete']['roles'])->not->toContain($role->id)
        ->and($rights['system.update']['developer_only'])->toBeTrue()
        // Every right has a name.
        ->and($rights->pluck('label')->filter(fn (string $label): bool => str_starts_with($label, 'capabilities.'))->all())->toBe([]);

    $this->actingAs(User::factory()->create())->get('/admin/access')->assertForbidden();
    $this->getJson("/admin/access/explain?user={$developer->id}&subject=page:dashboard")->assertForbidden();
});

test('the dashboard shows the cards of the modules, by right', function (): void {
    Order::query()->forceCreate([
        'number' => '2026-1', 'token' => str_repeat('a', 40), 'locale' => 'hu', 'currency' => 'HUF', 'email' => 'v@pelda.hu', 'name' => 'Vevő', 'billing' => [],
        'payment_key' => 'transfer', 'payment_name' => 'Átutalás', 'total_net' => 78_740_157, 'total_gross' => 100_000_000, 'status' => 'new', 'payment_status' => 'pending', 'holds_stock' => true,
    ]);
    $cards = fn (User $user) => collect($this->actingAs($user)->get('/admin')->assertOk()->inertiaProps('cards'))->keyBy('title');

    $developer = $cards(User::factory()->developer()->create());
    expect($developer['Mai rendelések']['value'])->toBe('1')
        ->and($developer['Mai rendelések']['note'])->toContain("10\u{a0}000\u{a0}Ft")
        ->and($developer['Mai rendelések']['lines'][0])->toMatchArray(['label' => 'Feldolgozásra vár', 'value' => '1'])
        ->and($developer->has('Űrlapok'))->toBeTrue()
        // Nothing measured, nothing recorded: no empty cards.
        ->and($developer->has('Teljesítmény'))->toBeFalse()->and($developer->has('Lead-források'))->toBeFalse();

    $role = Role::query()->forceCreate(['key' => 'urlapos', 'name' => 'Űrlapos', 'capabilities' => ['forms.submissions']]);
    expect($cards(User::factory()->create(['role_id' => $role->id]))->keys()->all())->toBe(['Űrlapok']);
});
