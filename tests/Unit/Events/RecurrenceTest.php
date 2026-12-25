<?php

declare(strict_types=1);

use App\Events\Recurrence;
use Carbon\CarbonImmutable;

/** @param array<string, mixed> $rule */
function recurring(string $first, array $rule, string $from = '2026-01-01', string $to = '2027-01-01'): array
{
    $at = fn (string $time): CarbonImmutable => CarbonImmutable::parse($time, 'Europe/Budapest');

    return array_map(fn (CarbonImmutable $start): string => $start->format('Y-m-d H:i'), Recurrence::of($rule)->starts($at($first), $at($from), $at($to)));
}

test('every kind of recurrence', function (): void {
    expect(recurring('2026-03-10 18:00', ['every' => 'never']))->toBe(['2026-03-10 18:00'])
        ->and(recurring('2026-03-10 18:00', ['every' => 'day', 'interval' => 2, 'until' => '2026-03-14']))->toBe(['2026-03-10 18:00', '2026-03-12 18:00', '2026-03-14 18:00'])
        // From a Tuesday, on Mondays and Thursdays of every second week: its own Monday is already over.
        ->and(recurring('2026-03-10 18:00', ['every' => 'week', 'interval' => 2, 'weekdays' => ['thu', 'mon'], 'until' => '2026-03-31']))->toBe(['2026-03-12 18:00', '2026-03-23 18:00', '2026-03-26 18:00'])
        // Six in the evening stays six when the clocks change (29 March).
        ->and(recurring('2026-03-24 18:00', ['every' => 'week', 'until' => '2026-04-07']))->toBe(['2026-03-24 18:00', '2026-03-31 18:00', '2026-04-07 18:00'])
        ->and(recurring('2026-01-31 09:00', ['every' => 'month', 'until' => '2026-04-30']))->toBe(['2026-01-31 09:00', '2026-02-28 09:00', '2026-03-31 09:00', '2026-04-30 09:00'])
        // The first Monday of the month; what is in the fifth week is the last one.
        ->and(recurring('2026-03-02 09:00', ['every' => 'month_weekday', 'until' => '2026-05-31']))->toBe(['2026-03-02 09:00', '2026-04-06 09:00', '2026-05-04 09:00'])
        ->and(recurring('2026-03-31 09:00', ['every' => 'month_weekday', 'until' => '2026-05-31']))->toBe(['2026-03-31 09:00', '2026-04-28 09:00', '2026-05-26 09:00'])
        ->and(recurring('2024-02-29 09:00', ['every' => 'year'], '2026-01-01', '2028-12-31'))->toBe(['2026-02-28 09:00', '2027-02-28 09:00', '2028-02-29 09:00']);
});

test('an old one without an end is counted from now, and wrong rules do no harm', function (): void {
    $days = recurring('1990-01-01 08:00', ['every' => 'day'], '2026-06-01', '2026-06-04');
    expect($days)->toBe(['2026-06-01 08:00', '2026-06-02 08:00', '2026-06-03 08:00'])
        ->and(recurring('1990-01-01 08:00', ['every' => 'month', 'interval' => 5], '2026-01-01', '2026-12-31'))->toBe(['2026-04-01 08:00', '2026-09-01 08:00'])
        ->and(recurring('2026-03-10 18:00', ['every' => 'week', 'interval' => 'x', 'weekdays' => 'mon', 'until' => 5], to: '2026-03-20'))->toHaveCount(2)
        ->and(recurring('2026-03-10 18:00', ['every' => 'week', 'until' => '2025-01-01']))->toBe([]);
});
