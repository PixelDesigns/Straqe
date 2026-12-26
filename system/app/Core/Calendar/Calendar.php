<?php

declare(strict_types=1);

namespace App\Core\Calendar;

use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** The file every calendar opens (iCalendar, RFC 5545), and the link that adds to Google Calendar. */
final class Calendar
{
    /** @param list<CalendarItem> $items */
    public static function file(string $name, array $items): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Straqe//Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:'.self::text($name)];

        foreach ($items as $item) {
            $lines = [...$lines, 'BEGIN:VEVENT', 'UID:'.self::text($item->uid), 'DTSTAMP:'.self::moment(CarbonImmutable::now()),
                ...($item->allDay
                    ? ['DTSTART;VALUE=DATE:'.$item->start->format('Ymd'), 'DTEND;VALUE=DATE:'.$item->end->format('Ymd')]
                    : ['DTSTART:'.self::moment($item->start), 'DTEND:'.self::moment($item->end)]),
                'SUMMARY:'.self::text($item->title),
                ...($item->place === '' ? [] : ['LOCATION:'.self::text($item->place)]),
                ...($item->text === '' ? [] : ['DESCRIPTION:'.self::text($item->text)]),
                // An address is not a text: nothing in it is escaped, but a line break would start a new property.
                ...($item->url === '' ? [] : ['URL:'.preg_replace('/[\x00-\x20\x7f]/', '', $item->url)]),
                ...($item->isCancelled ? ['STATUS:CANCELLED'] : []),
                'END:VEVENT'];
        }

        return implode("\r\n", array_map(self::fold(...), [...$lines, 'END:VCALENDAR']))."\r\n";
    }

    public static function response(string $name, string $fileName, CalendarItem ...$items): Response
    {
        return new Response(self::file($name, array_values($items)), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9-]+/', '-', $fileName).'.ics"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public static function googleUrl(CalendarItem $item): string
    {
        return 'https://calendar.google.com/calendar/render?'.http_build_query(array_filter([
            'action' => 'TEMPLATE',
            'text' => $item->title,
            'dates' => $item->allDay ? $item->start->format('Ymd').'/'.$item->end->format('Ymd') : self::moment($item->start).'/'.self::moment($item->end),
            'location' => $item->place,
            // Google takes no longer address than this.
            'details' => mb_substr(trim($item->text."\n\n".$item->url), 0, 1000),
        ], fn (string $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    private static function moment(CarbonImmutable $time): string
    {
        return $time->utc()->format('Ymd\THis\Z');
    }

    private static function text(string $text): string
    {
        $text = (string) preg_replace('/[\x00-\x09\x0b\x0c\x0e-\x1f\x7f]/', ' ', str_replace("\r\n", "\n", $text));

        return str_replace(['\\', ';', ',', "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }

    /** No line is longer than 75 bytes; a letter is never cut in two. */
    private static function fold(string $line): string
    {
        $out = '';

        while (strlen($line) > 75) {
            $part = mb_strcut($line, 0, $out === '' ? 75 : 74, 'UTF-8');
            $out .= ($out === '' ? '' : "\r\n ").$part;
            $line = substr($line, strlen($part));
        }

        return $out === '' ? $line : $out."\r\n ".$line;
    }
}
