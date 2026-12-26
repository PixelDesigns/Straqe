<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

/** A document the provider has made. */
final readonly class Issued
{
    public function __construct(public string $number, public ?string $providerId = null) {}
}
