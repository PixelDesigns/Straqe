<?php

declare(strict_types=1);

namespace App\Core\Calendar;

use Carbon\CarbonImmutable;

/** Something for the visitor's own calendar: an event, a talk, a booking. */
final readonly class CalendarItem
{
    /**
     * @param  string  $uid  the same for the same thing: a file opened again changes it, adds nothing
     * @param  CarbonImmutable  $start  for a whole day: midnight in the time zone of the site
     * @param  CarbonImmutable  $end  not included; for a whole day: the midnight after the last one
     */
    public function __construct(
        public string $uid,
        public string $title,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public bool $allDay = false,
        public string $place = '',
        public string $text = '',
        public string $url = '',
        public bool $isCancelled = false,
    ) {}
}
