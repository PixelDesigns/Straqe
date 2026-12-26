<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Service;
use App\Booking\Models\Session;
use Carbon\CarbonImmutable;

/** What a customer picked. */
final readonly class Choice
{
    public function __construct(
        public Service $service,
        public ?string $locationId = null,
        public ?string $staffId = null,
        public int $units = 1,
        public int $people = 1,
        public int $weeks = 1,
        /** The start of a time, or the (first) day. */
        public ?CarbonImmutable $start = null,
        public ?Session $session = null,
        /** Of a request: morning, afternoon, evening. */
        public ?string $part = null,
    ) {}
}
