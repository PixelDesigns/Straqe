<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Schema\SchemaRepository;
use App\Core\Analytics\GoogleAnalytics;
use App\Core\Backup\BackupFolders;
use App\Core\Backup\BackupRestore;
use App\Core\Backup\SqlDump;
use App\Core\Http\ClientIp;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\SystemHealth;
use App\Core\System\WebExposure;
use App\Core\Users\UserService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/*
 * What the security review of 2026-12-19 found (D-108): each test is an
 * attack that worked, or a limit that was missing.
 */

test('the link of a password reset leads to the site, whatever host the request names', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    $this->post('http://tamado.hu/admin/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user): bool {
        $link = (string) $mail->toMail($user)->actionUrl;
        expect($link)->toStartWith(rtrim(config()->string('app.url'), '/').'/admin/reset-password/')->not->toContain('tamado');

        return true;
    });
});

test('one address cannot try many accounts, nor many addresses one account', function (): void {
    $login = fn (string $email, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/admin/login', ['email' => $email, 'password' => 'rossz']);

    foreach (range(1, 30) as $n) {
        $login("ember{$n}@example.com", '192.0.2.1')->assertSessionHasErrors();
    }

    $user = User::factory()->create();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertGuest();

    foreach (range(1, 50) as $n) {
        $login($user->email, "198.51.100.{$n}");
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertGuest();

    $this->travel(61)->minutes();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($user);
});

test('an IPv6 customer counts as one visitor', function (string $ip, string $key): void {
    expect(ClientIp::key(Request::create('/', server: ['REMOTE_ADDR' => $ip])))->toBe($key);
})->with([
    ['2001:db8:1:2:aaaa::1', '2001:db8:1:2::/64'],
    ['2001:db8:1:2:bbbb::9', '2001:db8:1:2::/64'],
    ['192.0.2.7', '192.0.2.7'],
    ['::ffff:192.0.2.7', '::ffff:192.0.2.7'],
]);

test('after a corrected address the first invitation is worth nothing', function (): void {
    $user = User::factory()->invited()->create(['email' => 'elgepelt@example.com']);
    $old = app(UserService::class)->invitationUrl($user);
    $this->get($old)->assertOk();

    $user->forceFill(['email' => 'helyes@example.com'])->save();
    $this->get($old)->assertRedirect('/admin/login');
    $this->post($old, ['name' => 'Idegen', 'password' => 'egy-hosszu-jelszo-1', 'password_confirmation' => 'egy-hosszu-jelszo-1'])->assertRedirect('/admin/login');
    $this->assertGuest();
    $this->get(app(UserService::class)->invitationUrl($user->fresh()))->assertOk();
});

test('an administrator cannot put a Tag Manager container on the site, a developer can', function (): void {
    $form = ['gtm' => 'GTM-ABC1234', 'ga4' => 'G-ABC1234', 'mode' => 'basic', 'custom_category' => 'statistics'];
    $this->actingAs(User::factory()->admin()->create())->put('/admin/site/consent', $form)->assertSessionHasNoErrors();
    expect(app(Settings::class)->string('tracking.gtm'))->toBe('')->and(app(Settings::class)->string('tracking.ga4'))->toBe('G-ABC1234');

    $this->actingAs(User::factory()->developer()->create())->put('/admin/site/consent', $form);
    expect(app(Settings::class)->string('tracking.gtm'))->toBe('GTM-ABC1234');
});

test('a copy is made only of what the user may work on', function (): void {
    $role = Role::query()->forceCreate(['key' => 'segito', 'name' => 'Segítő', 'capabilities' => ['entries.page.view', 'entries.page.edit', 'entries.page.create']]);
    $helper = User::factory()->create(['role_id' => $role->id]);
    $other = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Másé', User::factory()->create());

    $this->actingAs($helper)->post("/admin/content/page/{$other->id}/duplicate")->assertForbidden();
});

test('search and replace does not reach the developer\'s own types', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $types = collect($this->get('/admin/content-replace')->inertiaProps('types'))->pluck('key');
    $internal = collect(app(SchemaRepository::class)->get()->types)->filter(fn ($type): bool => $type->access !== null)->keys();

    expect($types)->toContain('page')->and($internal)->not->toBeEmpty()->and($types->intersect($internal)->all())->toBe([]);
    $this->postJson('/admin/content-replace/search', ['search' => 'ab', 'types' => [$internal->first()], 'parts' => ['title']])->assertJsonValidationErrors('types.0');
});

test('the backups ask for the password, not only for an open session', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get('/admin/system/backups')->assertRedirect('/admin/user/confirm-password');
});

test('nothing that could run comes back from a backup', function (string $file, bool $accepted): void {
    expect(app(BackupFolders::class)->accepts('media', $file))->toBe($accepted);
})->with([
    ['2026/12/kep.jpg', true], ['2026/12/kep-800x600.webp', true], ['x.php', false], ['x.PHP', false], ['x.phtml', false],
    ['.htaccess', false], ['2026/.user.ini', false], ['x.php.jpg', false], ['x.unknown', false], ['x', false],
]);

test('a dump with a foreign statement is refused', function (string $line): void {
    $file = tempnam(sys_get_temp_dir(), 'cms');
    file_put_contents($file, SqlDump::SESSION.";\n{$line}\n");

    try {
        expect(fn () => SqlDump::run($file, 0, microtime(true) + 5, ['redirects']))->toThrow(RuntimeException::class);
    } finally {
        unlink($file);
    }
})->with([
    'another table' => ["INSERT INTO `jobs` VALUES (1,'default','O:8:\"stdClass\":0:{}');"],
    'another statement' => ['GRANT ALL ON *.* TO cms;'],
    'a changed session' => ["SET GLOBAL general_log = 'ON';"],
    'a comment before it' => ['/**/INSERT INTO `redirects` VALUES (1);'],
]);

test('a restore that was killed does not close the site for ever', function (): void {
    config(['cms.backup_path' => storage_path('framework/testing/restore-'.uniqid())]);
    File::ensureDirectoryExists(dirname(BackupRestore::stateFile()));
    file_put_contents(BackupRestore::stateFile(), json_encode(['status' => 'running', 'phase' => 'files', 'token' => str_repeat('a', 40)]));
    expect(BackupRestore::isRunning())->toBeTrue();

    touch(BackupRestore::stateFile(), time() - 3700);
    expect(BackupRestore::isRunning())->toBeFalse();
    File::deleteDirectory(dirname(BackupRestore::stateFile()));
});

test('the signed request of the statistics goes only to Google', function (): void {
    $key = GoogleAnalytics::parse((string) json_encode(['type' => 'service_account', 'client_email' => 'a@b.hu', 'private_key' => 'x', 'token_uri' => 'https://tamado.hu/token']));
    expect($key['token_uri'] ?? null)->toBe('https://oauth2.googleapis.com/token');
});

test('the site notices when its inner files can be read from outside', function (): void {
    $exposure = app(WebExposure::class);
    $canary = storage_path('framework/cms-proba.txt');

    Http::fake(fn () => Http::response((string) file_get_contents($canary)));
    expect($exposure->check('https://pelda.hu'))->toBeTrue()->and(is_file($canary))->toBeFalse();
    Http::assertSent(fn ($request): bool => $request->url() === 'https://pelda.hu/storage/framework/cms-proba.txt');
});

test('a refusal is safe, and no answer is not taken for one', function (): void {
    Http::fake(['https://pelda.hu/*' => Http::response('Forbidden', 403), 'https://nincs.hu/*' => fn () => throw new ConnectionException('x')]);

    expect(app(WebExposure::class)->check('https://pelda.hu'))->toBeFalse()
        ->and(app(WebExposure::class)->check('https://nincs.hu'))->toBeNull();
});

test('the health page warns of exposed files and of a proxy nobody named', function (): void {
    $this->actingAs(User::factory()->developer()->create());
    $checks = fn () => collect(json_decode((string) json_encode(app(SystemHealth::class)->checks()), true))->keyBy('key');
    expect($checks()['exposed']['status'])->toBe('ok')->and($checks()->has('proxy'))->toBeFalse();

    app(Settings::class)->set(['system.exposed' => 'yes']);
    request()->headers->set('X-Forwarded-For', '203.0.113.5');
    expect($checks()['exposed']['status'])->toBe('error')->and($checks()['proxy']['status'])->toBe('warning');

    config(['cms.trusted_proxies' => '10.0.0.1']);
    expect($checks()->has('proxy'))->toBeFalse();
});

test('the header that lists every file of an admin page is not sent: Apache refuses it over 8 KB', function (): void {
    expect(app(Kernel::class)->getMiddlewareGroups()['web'])
        ->not->toContain(AddLinkHeadersForPreloadedAssets::class);
});
