<?php

declare(strict_types=1);

use App\Api\ApiKey;
use App\Core\Models\ActivityLogEntry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Rendering\Redirects\Redirect;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

/** Admin URLs an editor without extra rights must not reach. */
dataset('protected pages', [
    '/admin/users', '/admin/roles', '/admin/roles/create',
    '/admin/site/general', '/admin/site/mail', '/admin/site/security',
    '/admin/system/health', '/admin/system/log',
]);

test('an editor gets 403', function (string $path): void {
    $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
})->with('protected pages');

test('a developer reaches it', function (string $path): void {
    $this->actingAs(User::factory()->developer()->create())->get($path)->assertOk();
})->with('protected pages');

test('an editor cannot write anything either', function (): void {
    $target = User::factory()->create();
    $role = Role::query()->where('key', Role::EDITOR)->sole();
    $redirect = Redirect::query()->forceCreate(['source' => '/a', 'target' => '/b', 'status' => 301]);
    [$apiKey] = ApiKey::issue('Teszt', null);
    $checked = 0;
    $this->actingAs(User::factory()->create());

    foreach (Route::getRoutes() as $route) {
        $name = (string) $route->getName();

        if (! str_starts_with($name, 'users.') && ! str_starts_with($name, 'roles.') && ! str_starts_with($name, 'site.')) {
            continue;
        }

        foreach (array_diff($route->methods(), ['GET', 'HEAD', 'PATCH']) as $method) {
            $path = '/'.str_replace(['{user}', '{role}', '{redirect}', '{key}'], [(string) $target->id, (string) $role->id, $redirect->id, $apiKey->id], $route->uri());
            // Valid input, so validation cannot hide a missing check.
            $this->json($method, $path, [
                'name' => 'X', 'email' => 'x@example.com', 'role_id' => $role->id,
                'capabilities' => [], 'requires_two_factor' => false,
            ])->assertForbidden();
            $checked++;
        }
    }

    expect($checked)->toBe(35);
});

test('the menu only shows what the user may open, grouped into submenus', function (): void {
    // "Felhasználók › Szerepkörök" for the items of a submenu.
    $titles = fn (User $user): array => collect(
        $this->actingAs($user)->get('/admin')->inertiaProps('navigation'),
    )->flatMap(fn (array $group): array => collect($group['items'])->flatMap(
        fn (array $item): array => isset($item['children'])
            ? array_map(fn (array $child): string => "{$item['title']} › {$child['title']}", $item['children'])
            : [$item['title']],
    )->all())->all();

    expect($titles(User::factory()->create()))->toBe([
        'Kezdőlap', 'Oldalak',
        'Bejegyzések › Összes', 'Bejegyzések › Kategóriák', 'Bejegyzések › Címkék', 'Bejegyzések › Hozzászólások',
        'Webshop › Rendelések', 'Webshop › Vevők', 'Webshop › Elállások', 'Webshop › Termékek', 'Webshop › Termékkategóriák', 'Webshop › Kuponok', 'Webshop › Import és export',
        'Események › Összes', 'Események › Eseménykategóriák', 'Események › Előadók',
        'Referenciák › Összes', 'Referenciák › Iparágak',
        'Szolgáltatások', 'Médiatár', 'Űrlapok',
    ])
        ->and($titles(User::factory()->admin()->create()))->toContain('Felhasználók › Jogosultságok', 'Beállítások › Általános', 'Beállítások › E-mail')
        ->not->toContain('Felhasználók › Szerepkörök')
        ->and($titles(User::factory()->developer()->create()))->toContain(
            'Felhasználók › Szerepkörök', 'Beállítások › Biztonság', 'Beállítások › Tartalom', 'Beállítások › Médiatár',
            'Eszközök › Rendszerállapot', 'Eszközök › Tevékenységnapló', 'Eszközök › Keresés és csere', 'Fejlesztés › Modulok', 'Fejlesztés › Tartalomtípusok',
            'Kereső és mérés › SEO', 'Integrációk › Hírlevél és captcha', 'Design', 'Sablonok › Fejlécek',
        );
});

test('a custom role opens exactly the chosen pages', function (): void {
    $this->actingAs(User::factory()->developer()->create())
        ->post('/admin/roles', ['name' => 'Naplóolvasó', 'capabilities' => ['system.logs'], 'requires_two_factor' => false])
        ->assertRedirect('/admin/roles');

    $this->actingAs(User::factory()->role('naploolvaso')->create());
    $this->get('/admin/system/log')->assertOk();
    $this->get('/admin/system/health')->assertForbidden();
});

test('developer-only rights cannot be given to a role', function (): void {
    $this->actingAs(User::factory()->developer()->create())
        ->post('/admin/roles', ['name' => 'Trükkös', 'capabilities' => ['developer.roles'], 'requires_two_factor' => false])
        ->assertSessionHasErrors('capabilities.0');
});

test('built-in roles cannot be deleted, and the developer role cannot be edited', function (): void {
    $this->actingAs(User::factory()->developer()->create());
    $role = fn (string $key): int => Role::query()->where('key', $key)->sole()->id;

    $this->delete('/admin/roles/'.$role(Role::EDITOR))->assertForbidden();
    $this->get('/admin/roles/'.$role(Role::DEVELOPER).'/edit')->assertForbidden();

    $this->put('/admin/roles/'.$role(Role::ADMIN), ['name' => 'Főnök', 'capabilities' => [], 'requires_two_factor' => false]);
    expect(Role::query()->where('key', Role::ADMIN)->sole())->name->toBe('Főnök')->requires_two_factor->toBeTrue();
});

test('a role in use cannot be deleted', function (): void {
    $this->actingAs(User::factory()->developer()->create());
    $this->post('/admin/roles', ['name' => 'Ideiglenes', 'capabilities' => [], 'requires_two_factor' => false]);
    $role = Role::query()->where('key', 'ideiglenes')->sole();
    $user = User::factory()->role('ideiglenes')->create();

    $this->delete("/admin/roles/{$role->id}")->assertSessionHasErrors('role');

    $user->delete();
    $this->delete("/admin/roles/{$role->id}")->assertSessionHasNoErrors();
    expect(Role::query()->whereKey($role->id)->exists())->toBeFalse();
});

test('the log page shows Hungarian labels and filters by action', function (): void {
    ActivityLogEntry::query()->create(['action' => 'auth.failed', 'meta' => ['email' => 'valaki@example.com'], 'ip' => '192.0.2.1']);
    ActivityLogEntry::query()->create(['action' => 'auth.login', 'meta' => []]);

    $this->actingAs(User::factory()->developer()->create())
        ->get('/admin/system/log?action=auth.failed')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.action', 'Sikertelen belépés')
            ->where('entries.data.0.details', 'valaki@example.com'));
});

test('admin pages carry the security headers', function (): void {
    // A running dev server (public/hot) would turn the policy off.
    app()->usePublicPath(storage_path('framework/testing'));
    $response = $this->actingAs(User::factory()->create())->get('/admin');

    expect($response->headers->get('Content-Security-Policy'))->toContain("script-src 'self' 'nonce-")
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse();

    expect($this->get('https://localhost/admin')->headers->has('Strict-Transport-Security'))->toBeTrue();
});
