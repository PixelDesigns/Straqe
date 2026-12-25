<?php

declare(strict_types=1);

namespace App\Events;

use Carbon\CarbonImmutable;

/** One item of a program: a talk, a break, a step of a process. Its times are those of the site. */
final readonly class Slot
{
    /**
     * @param  int  $number  its place in the program, from 1
     * @param  CarbonImmutable|null  $day  null for a step of a process
     * @param  CarbonImmutable|null  $start  null when only its day is known
     * @param  CarbonImmutable|null  $end  as given; until() when it counts
     * @param  list<Speaker>  $speakers
     */
    public function __construct(
        public int $number,
        public string $title,
        public ?CarbonImmutable $day,
        public ?CarbonImmutable $start,
        public ?CarbonImmutable $end,
        public string $text,
        public string $place,
        public string $online,
        public array $speakers,
        public string $track,
        public string $badge,
        public string $color,
        public string $note,
        private ?CarbonImmutable $next = null,
    ) {}

    /** Without an end of its own it lasts until the next one starts, at most an hour. */
    public function until(): ?CarbonImmutable
    {
        if ($this->start === null || $this->end !== null) {
            return $this->end;
        }

        $hour = $this->start->addHour();

        return $this->next !== null && $this->next->gt($this->start) && $this->next->lt($hour) ? $this->next : $hour;
    }
}
