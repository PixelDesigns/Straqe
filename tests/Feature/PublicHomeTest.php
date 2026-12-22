<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

// Keeps public pages cacheable: no session, no cookie, no query.
test('the home page works without a key and without a database', function (): void {
    config([
        'app.key' => null,
        'database.connections.mariadb.host' => '127.0.0.1',
        'database.connections.mariadb.port' => '1',
        'session.driver' => 'database',
        'cache.default' => 'database',
    ]);
    DB::purge();

    $this->get('/')
        ->assertOk()
        ->assertSee(__('public.home_title'))
        ->assertCookieMissing(config('session.cookie'));
});
