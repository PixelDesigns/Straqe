<?php

declare(strict_types=1);

use App\Core\Models\ActivityLogEntry;
use App\Core\Models\User;
use App\Core\Notifications\NewDeviceLogin;
use App\Core\Settings\Settings;
use App\Core\System\Cron;
use App\Core\System\DailyMaintenance;
use App\Core\System\ServerRequirements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// The nightly backup (M14) would copy the real media folder into the real
// storage folder: the scheduler is tested without it.
beforeEach(fn () => app(Settings::class)->set(['backup.schedule' => 'off']));

/** @return array<string, mixed> */
function healthCheck(string $key): array
{
    return collect(test()->get('/admin/system/health')->inertiaProps('checks'))->firstWhere('key', $key);
}

test('the health page warns when the cron has not run for 10 minutes', function (): void {
    $this->actingAs(User::factory()->developer()->create());
    expect(healthCheck('cron'))->status->toBe('error')->value->toBe('még soha');

    Artisan::call('schedule:run');
    expect(healthCheck('cron')['status'])->toBe('ok');

    $this->travel(9)->minutes();
    expect(healthCheck('cron')['status'])->toBe('ok');

    $this->travel(2)->minutes();
    expect(healthCheck('cron')['status'])->toBe('error');
});

test('the scheduler works through the queue', function (): void {
    config(['queue.default' => 'database']);
    $user = User::factory()->create();
    $user->notify(new NewDeviceLogin('most', '192.0.2.1', 'Teszt', 'https://example.com'));
    expect(DB::table('jobs')->count())->toBe(1);

    Artisan::call('schedule:run');

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('the nightly maintenance runs once a day, whatever minute the cron comes', function (): void {
    $maintenance = app(DailyMaintenance::class);
    $old = ActivityLogEntry::query()->create(['action' => 'auth.login', 'meta' => []]);
    $old->forceFill(['created_at' => now()->subDays(800)])->save();

    $this->travelTo(CarbonImmutable::parse('2026-12-17 02:58', 'Europe/Budapest'));
    expect($maintenance->isDue())->toBeFalse();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 03:03', 'Europe/Budapest'));
    expect($maintenance->isDue())->toBeTrue();

    Artisan::call('schedule:run');

    expect($maintenance->isDue())->toBeFalse()
        ->and(ActivityLogEntry::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(app(Settings::class)->integer('system.disk_usage'))->toBeGreaterThan(0);

    $this->travel(1)->days();
    expect($maintenance->isDue())->toBeTrue();
});

test('the cron command is complete', function (): void {
    expect(app(Cron::class)->command())
        ->toStartWith(PHP_BINDIR.'/php ')
        ->toContain(base_path('artisan'), 'schedule:run');
});

test('only recent MariaDB versions are accepted', function (string $version, bool $accepted): void {
    expect(ServerRequirements::acceptsDatabase($version))->toBe($accepted);
})->with([
    ['11.4.14-MariaDB', true],
    ['10.11.6-MariaDB-log', true],
    ['5.5.5-10.11.6-MariaDB', true],
    ['10.6.18-MariaDB', false],
    ['8.4.2', false],
]);

test('the nightly maintenance forgets what only piles up with visitors\' data in it', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 03:03', 'Europe/Budapest'));
    config(['cache.default' => 'database']);
    DB::table('cache')->insert([
        ['key' => 'form:1|203.0.113.7', 'value' => 'i:1;', 'expiration' => now()->subHour()->getTimestamp()],
        ['key' => 'form:1|203.0.113.8', 'value' => 'i:1;', 'expiration' => now()->addHour()->getTimestamp()],
    ]);
    $job = fn (int $days): array => ['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{"to":"valaki@example.com"}', 'exception' => 'x', 'failed_at' => now()->subDays($days)];
    DB::table('failed_jobs')->insert([$job(40), $job(3)]);

    app(DailyMaintenance::class)->run();

    expect(DB::table('cache')->pluck('key')->all())->toBe(['form:1|203.0.113.8'])
        ->and(DB::table('failed_jobs')->count())->toBe(1);
});
