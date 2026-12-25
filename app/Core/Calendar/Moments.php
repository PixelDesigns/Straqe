<?php

declare(strict_types=1);

namespace App\Core\Calendar;

use Carbon\CarbonImmutable;

/** Dates and times as people read them, in the language drawn. The times given are those of the site. */
final class Moments
{
    public static function day(CarbonImmutable $day, ?string $locale = null): string
    {
        return self::write($day, 'day', $locale);
    }

    public static function time(CarbonImmutable $time, ?string $locale = null): string
    {
        return self::write($time, 'time', $locale);
    }

    /** "2026. szeptember 15., kedd 18:00–20:00"; without an end only the start. */
    public static function range(CarbonImmutable $start, ?CarbonImmutable $end, bool $allDay, ?string $locale = null): string
    {
        $from = self::day($start, $locale).($allDay ? '' : ' '.self::time($start, $locale));

        return match (true) {
            $end === null => $from,
            $start->isSameDay($end) => $allDay ? $from : $from.'–'.self::time($end, $locale),
            // Over midnight, but not another day of it: "22:00–02:00".
            ! $allDay && $end->diffInHours($start, true) < 12 => $from.'–'.self::time($end, $locale),
            default => $from.' – '.self::day($end, $locale).($allDay ? '' : ' '.self::time($end, $locale)),
        };
    }

    /** "szept. 15. 18:00", where there is little room. */
    public static function short(CarbonImmutable $start, bool $allDay): string
    {
        return self::write($start, 'short', null).($allDay ? '' : ' '.self::time($start));
    }

    /** "szept." */
    public static function month(CarbonImmutable $day): string
    {
        return self::write($day, 'month', null);
    }

    private static function write(CarbonImmutable $moment, string $format, ?string $locale): string
    {
        $locale ??= app()->getLocale();

        return $moment->settings(['locale' => $locale])->isoFormat((string) __("calendar.{$format}", [], $locale));
    }
}
