<?php

declare(strict_types=1);

use App\Core\Models\User;
use Illuminate\Support\Facades\DB;

test('the connection works in UTC', function (): void {
    expect(DB::scalar('select @@session.time_zone'))->toBe('+00:00');
});

test('saving works in the hour the clocks skip', function (): void {
    $this->travelTo('2027-03-28 02:30:00');

    expect(User::factory()->create()->refresh()->created_at?->toDateTimeString())->toBe('2027-03-28 02:30:00');
});
