<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');
pest()->use(RefreshDatabase::class)->in('Feature/Core', 'Feature/Media', 'Feature/Builder', 'Feature/Rendering', 'Feature/Forms', 'Feature/Comments', 'Feature/Events', 'Feature/Booking', 'Feature/Shop');

/**
 * An empty database for the tests that cannot run in a transaction. Building
 * every table takes many seconds, so it happens once: after that the rows go
 * and those of the migrations (the roles) come back. Built again when a test
 * left the tables different.
 */
function cleanDatabase(): void
{
    static $clean = null;

    $database = DB::getDatabaseName();
    $shape = fn (): string => hash('xxh128', (string) json_encode(DB::select('select table_name, column_name, column_type, is_nullable, column_key from information_schema.columns where table_schema = ? order by table_name, ordinal_position', [$database])));

    if ($clean === null || $clean['shape'] !== $shape()) {
        Artisan::call('migrate:fresh');
        $rows = [];

        foreach (Schema::getTableListing($database, schemaQualified: false) as $table) {
            $rows[$table] = DB::table($table)->get()->map(fn (stdClass $row): array => (array) $row)->all();
        }

        $clean = ['shape' => $shape(), 'rows' => $rows];

        return;
    }

    Schema::withoutForeignKeyConstraints(function () use ($clean): void {
        foreach ($clean['rows'] as $table => $rows) {
            DB::table($table)->delete();
            DB::table($table)->insert($rows);
        }
    });
}
