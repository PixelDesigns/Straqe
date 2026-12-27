<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

/** A parcel the carrier knows. */
final readonly class Sent
{
    /**
     * @param  string  $number  the customer follows it with this
     * @param  string|null  $label  the file itself, to print; null when it came later or not readable: the parcel is there all the same
     * @param  string|null  $reference  the carrier's own id, when it is not the number
     */
    public function __construct(public string $number, public ?string $label = null, public string $format = 'pdf', public ?string $reference = null) {}
}
