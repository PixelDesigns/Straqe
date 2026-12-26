<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonImmutable;

/** A time that can be booked, and who is free then. */
final readonly class Offer
{
    /** @param list<string|null> $staff null: nobody in particular, the site has no staff */
    public function __construct(public CarbonImmutable $start, public CarbonImmutable $end, public array $staff) {}
}
