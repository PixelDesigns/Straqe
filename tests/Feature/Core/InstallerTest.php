<?php

declare(strict_types=1);

use App\Core\Install\EnvironmentFile;
use App\Core\Install\InstallCode;
use App\Core\Models\User;
use App\Core\Modules\ModuleState;
use App\Core\Settings\Settings;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    // The installer speaks the language of the browser.
    $this->withHeader('Accept-Language', 'hu-HU,hu;q=0.9,en;q=0.8');
    $this->directory = storage_path('framework/testing/install-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($this->directory);

    // Never the real .env of the developer.
    $this->envFile = $this->directory.'/.env';
    app()->bind(EnvironmentFile::class, fn (): EnvironmentFile => new EnvironmentFile($this->envFile));
    config([
        'cms.installed_file' => $this->directory.'/installed.json',
        'cms.install_code_file' => $this->directory.'/install-code.txt',
    ]);
    // The installer writes what a new site begins without.
    app()->instance(ModuleState::class, new ModuleState($this->directory.'/modules.json'));
});

afterEach(fn () => File::deleteDirectory($this->directory));

function databaseInput(): array
{
    $connection = config('database.connections.mariadb');

    return [
        'host' => $connection['host'], 'port' => $connection['port'], 'database' => $connection['database'],
        'username' => $connection['username'], 'password' => $connection['password'],
    ];
}

$site = ['name' => 'Minta Kft.', 'locale' => 'hu', 'timezone' => 'Europe/Budapest', 'admin_path' => 'kezelo'];
$account = ['name' => 'Kovács Éva', 'email' => 'Dev@example.com', 'password' => 'egy-hosszu-jelszo', 'password_confirmation' => 'egy-hosszu-jelszo'];

test('everything leads to the installer first', function (): void {
    $this->get('/')->assertRedirect('/install');
    $this->get('/admin/login')->assertRedirect('/install');
    $this->get('/up')->assertOk();
});

test('the first visit creates the key and closes the .env file to others', function (): void {
    config(['app.key' => null]);

    $this->get('/install')->assertRedirect('/install');

    $values = Dotenv::parse(File::get($this->envFile));
    expect($values)->toMatchArray(['APP_ENV' => 'production', 'APP_DEBUG' => 'false'])
        ->and($values['APP_KEY'])->toStartWith('base64:')
        ->and(substr(sprintf('%o', fileperms($this->envFile)), -3))->toBe('600');
});

test('no step opens without the code', function (): void {
    $this->get('/install')->assertOk()->assertDontSee(File::get($this->directory.'/install-code.txt'));

    foreach (['database', 'site', 'account'] as $step) {
        $this->get("/install/{$step}")->assertRedirect('/install');
        $this->post("/install/{$step}")->assertRedirect('/install');
    }

    $this->post('/install', ['code' => 'ROSSZ-KOD'])->assertSessionHasErrors('code');
    $this->post('/install', ['code' => ''])->assertSessionHasErrors('code');
});

test('the whole installation', function () use ($site, $account): void {
    $this->get('/install');
    $code = strtolower(str_replace('-', ' ', File::get($this->directory.'/install-code.txt')));
    $this->post('/install', ['code' => $code])->assertRedirect('/install/database');

    $this->post('/install/database', databaseInput())->assertSessionHasNoErrors()->assertRedirect('/install/site');
    $this->post('/install/site', $site)->assertSessionHasNoErrors()->assertRedirect('/install/account');
    $this->withHeader('X-Inertia', 'true')->post('/install/account', $account)
        ->assertConflict()
        ->assertHeader('X-Inertia-Location', '/kezelo/login?installed=1');

    $user = User::query()->sole();
    expect($user)->email->toBe('dev@example.com')
        ->and($user->role->isDeveloper())->toBeTrue()
        ->and(app(Settings::class)->get('site.name'))->toBe('Minta Kft.')
        ->and(Dotenv::parse(File::get($this->envFile)))->toMatchArray([
            'ADMIN_PATH' => 'kezelo',
            'APP_URL' => config('app.url'),
            'DB_DATABASE' => 'cms_testing',
        ]);

    expect(json_decode(File::get($this->directory.'/modules.json'), true)['modules'])->toBe(['comments', 'languages', 'popups']);

    // Locked for good, and the code is gone.
    expect(is_file($this->directory.'/install-code.txt'))->toBeFalse();
    $this->get('/install')->assertNotFound();
    $this->post('/install', ['code' => $code])->assertNotFound();
    $this->post('/install/account', $account)->assertNotFound();
    $this->get('/')->assertOk();
});

test('bad database settings get a clear answer', function (array $change, string $message): void {
    $this->withSession(['install.unlocked' => true])
        ->post('/install/database', [...databaseInput(), ...$change])
        ->assertSessionHasErrors('database');

    expect(session('errors')->first('database'))->toContain($message)
        ->and(is_file($this->envFile))->toBeFalse();
})->with([
    'password' => [['password' => 'rossz'], 'elutasította a belépést'],
    'port' => [['port' => 1], 'nem érhető el'],
]);

test('a database with an installation in it is refused', function (): void {
    // Committed outside the test transaction, because the probe connects on its own.
    config(['database.connections.outside' => config('database.connections.mariadb')]);
    $outside = DB::connection('outside');
    $id = $outside->table('users')->insertGetId([
        'name' => 'Régi', 'email' => 'regi@example.com', 'password' => 'x',
        'role_id' => $outside->table('roles')->value('id'),
    ]);

    try {
        $this->withSession(['install.unlocked' => true])
            ->post('/install/database', databaseInput())
            ->assertSessionHasErrors('database');
    } finally {
        $outside->table('users')->delete($id);
    }
});

test('the admin path cannot clash with something else', function (string $path) use ($site): void {
    $this->withSession(['install.unlocked' => true, 'install.database' => true])
        ->post('/install/site', [...$site, 'admin_path' => $path])
        ->assertSessionHasErrors('admin_path');
})->with(['install', 'assets', 'system', 'site', 'Admin', 'a/b', '../x', '']);

test('special characters survive the .env file', function (string $value): void {
    $file = new EnvironmentFile($this->envFile);
    $file->set(['DB_PASSWORD' => 'elso', 'OTHER' => 'marad']);
    $file->set(['DB_PASSWORD' => $value]);

    expect(Dotenv::parse(File::get($this->envFile)))->toBe(['DB_PASSWORD' => $value, 'OTHER' => 'marad']);
})->with(['a"b', 'a\\b', 'a$b${OTHER}', "a'b #c = d", 'árvíztűrő', '$1\\1', '']);

test('a line break cannot smuggle in another variable', function (): void {
    (new EnvironmentFile($this->envFile))->set(['DB_PASSWORD' => "x\nAPP_DEBUG=true"]);
})->throws(InvalidArgumentException::class);

test('the code is readable and needs an exact match', function (): void {
    $code = new InstallCode($this->directory.'/code.txt');
    expect($code->matches(''))->toBeFalse();

    $code->ensureExists();
    $value = trim(File::get($this->directory.'/code.txt'));
    expect($value)->toMatch('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/')
        ->and($code->matches($value))->toBeTrue()
        ->and($code->matches(substr($value, 0, -1)))->toBeFalse();
});

test('the installer speaks the language of the browser, or the one chosen on its first page', function () use ($account): void {
    $this->withHeader('Accept-Language', 'de-DE,de;q=0.9,en;q=0.8')->get('/install')->assertSee('<html lang="en"', false);
    $this->get('/install?language=hu')->assertSee('<html lang="hu"', false);
    $this->get('/install')->assertSee('<html lang="hu"', false);
    $this->get('/install?language=en')->assertSee('<html lang="en"', false);

    $code = File::get($this->directory.'/install-code.txt');
    $this->post('/install', ['code' => 'WRONG'])->assertSessionHasErrors(['code' => 'The code does not match. Copy it exactly from the file.']);
    $this->post('/install', ['code' => $code])->assertRedirect('/install/database');
    $this->post('/install/database', databaseInput())->assertSessionHasNoErrors();
    $this->post('/install/site', ['name' => 'Sample Ltd', 'locale' => 'en', 'timezone' => 'Europe/London', 'admin_path' => 'manage'])->assertSessionHasNoErrors();
    $this->post('/install/account', $account)->assertSessionHasNoErrors();

    expect(User::query()->sole()->locale)->toBe('en');
});
