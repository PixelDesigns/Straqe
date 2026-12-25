<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonImmutable;

/** Opening hours of a week: {"mon": [["09:00", "12:00"], ["13:00", "17:00"]], …}; a day that is missing is closed. */
final class Hours
{
    public const array DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** Parts of one day. */
    public const int PARTS = 4;

    /**
     * Only what is right of it, in order; parts that meet become one.
     *
     * @return array<string, list<array{string, string}>>
     */
    public static function clean(mixed $hours): array
    {
        $week = [];

        foreach (self::DAYS as $day) {
            $parts = [];

            foreach (array_slice(is_array($hours) && is_array($hours[$day] ?? null) ? array_values($hours[$day]) : [], 0, self::PARTS) as $part) {
                [$from, $to] = [is_array($part) ? $part[0] ?? null : null, is_array($part) ? $part[1] ?? null : null];

                if (is_string($from) && is_string($to) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) === 1 && preg_match('/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/', $to) === 1 && $from < $to) {
                    $parts[] = [$from, $to];
                }
            }

            sort($parts);
            $joined = [];

            foreach ($parts as $part) {
                $last = array_key_last($joined);

                if ($last !== null && $part[0] <= $joined[$last][1]) {
                    $joined[$last][1] = max($joined[$last][1], $part[1]);
                } else {
                    $joined[] = $part;
                }
            }

            if ($joined !== []) {
                $week[$day] = $joined;
            }
        }

        return $week;
    }

    /**
     * What is in both.
     *
     * @param  list<array{string, string}>  $one
     * @param  list<array{string, string}>  $other
     * @return list<array{string, string}>
     */
    public static function both(array $one, array $other): array
    {
        $both = [];

        foreach ($one as [$from, $to]) {
            foreach ($other as [$start, $end]) {
                if (max($from, $start) < min($to, $end)) {
                    $both[] = [max($from, $start), min($to, $end)];
                }
            }
        }

        return $both;
    }

    /** The key of a day of the week. */
    public static function key(CarbonImmutable $day): string
    {
        return self::DAYS[$day->dayOfWeekIso - 1];
    }

    /** The time of that day; "24:00" is the next midnight. By the clock, also on the days it is changed. */
    public static function at(CarbonImmutable $day, string $time): CarbonImmutable
    {
        return $time === '24:00' ? $day->addDay()->startOfDay() : $day->setTimeFromTimeString($time);
    }
}
