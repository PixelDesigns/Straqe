<?php

declare(strict_types=1);

namespace App\Core\Payments;

use Carbon\CarbonInterface;

/** The payment is there at the provider; the customer pays it at the address. */
final readonly class Started
{
    public function __construct(public string $providerId, public string $url, public CarbonInterface $expiresAt) {}
}
