<?php

declare(strict_types=1);

namespace App\Core\Payments;

/** How a payment stands, as the provider itself tells it. */
final readonly class State
{
    /**
     * @param  string  $status  one of Payment's
     * @param  string|null  $currency  null when the provider does not tell it (its account has only one)
     */
    public function __construct(
        public string $status,
        public string $ref,
        public int $amount,
        public ?string $currency,
        public int $refunded = 0,
        public ?string $transactionId = null,
        public ?string $error = null,
    ) {}
}
