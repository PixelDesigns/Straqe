<?php

declare(strict_types=1);

use App\Core\Update\Standalone\DatabaseDump;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

// Works on the whole test database, so without the usual transaction.
beforeEach(function (): void {
    cleanDatabase();
    $this->file = storage_path('framework/testing/dump-'.bin2hex(random_bytes(4)).'.sql');
    $connection = config('database.connections.mariadb');
    $this->dump = new DatabaseDump([...$connection, 'port' => (int) $connection['port'], 'socket' => ''], $this->file);
});

afterEach(function (): void {
    File::delete($this->file);
    // The next test that needs a clean database builds it.
    RefreshDatabaseState::$migrated = false;
});

/** @return array<string, list<mixed>> */
function databaseContent(): array
{
    $content = [];

    foreach (Schema::getTableListing(schema: config('database.connections.mariadb.database'), schemaQualified: false) as $table) {
        $content[$table] = [
            DB::select("show create table `{$table}`")[0]->{'Create Table'},
            DB::table($table)->get()->map(fn (stdClass $row): array => (array) $row)->all(),
        ];
    }

    return $content;
}

test('every value survives, in as many slices as it takes', function (): void {
    $role = DB::table('roles')->value('id');
    DB::table('users')->insert([
        'id' => 7, 'name' => "Árvíztűrő \"O'Neil\" \\ 🚀", 'email' => "sor\ntörés\r\t\0\x1a;", 'password' => '',
        'role_id' => $role, 'created_at' => '2026-03-29 02:30:00', 'last_login_at' => null,
    ]);
    DB::table('settings')->insert(['key' => 'a', 'value' => '{"x":"a\\\\nb \\u0151 \\"q\\""}']);
    DB::table('activity_log')->insert(array_map(
        fn (int $i): array => ['user_id' => 7, 'action' => "a{$i}", 'meta' => '[]'],
        range(1, 1100),
    ));
    $before = databaseContent();

    $position = null;
    $slices = 0;

    do {
        // An already passed deadline forces the smallest possible slice.
        $position = $this->dump->save($position, 0.0);
        $slices++;
    } while (! $position['done']);

    expect($slices)->toBeGreaterThan(10);

    // What a failed migration may do.
    DB::table('users')->update(['name' => 'elrontva']);
    Schema::table('users', fn ($table) => $table->dropColumn('locale'));
    Schema::drop('activity_log');
    Schema::create('brand_new', fn ($table) => $table->id());

    $offset = 0;

    do {
        $offset = $this->dump->restore($offset, 0.0);
    } while ($offset !== null);

    expect(databaseContent())->toEqual($before);
});

test('an interrupted slice leaves no trace', function (): void {
    $position = $this->dump->save(null, 0.0);
    $clean = File::get($this->file);
    File::append($this->file, 'INSERT INTO half');

    $this->dump->save($position, 0.0);

    expect(File::get($this->file))->toStartWith($clean)->not->toContain('half');
});

test('the content of the cache is skipped, its table is kept', function (): void {
    DB::table('cache')->insert(['key' => 'x', 'value' => 'mulando', 'expiration' => 1]);

    $this->dump->save(null, microtime(true) + 30);

    expect(File::get($this->file))->toContain('CREATE TABLE `cache`')->not->toContain('mulando')
        ->and(substr(sprintf('%o', fileperms($this->file)), -3))->toBe('600');
});
