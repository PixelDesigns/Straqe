<?php

declare(strict_types=1);

namespace App\Booking;

use RuntimeException;

/** Why something cannot be booked, confirmed or moved: a key of booking_public.errors. */
final class BookingException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public function text(): string
    {
        return (string) __("booking_public.errors.{$this->reason}");
    }
}
