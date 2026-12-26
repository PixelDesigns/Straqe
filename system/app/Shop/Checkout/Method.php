<?php

declare(strict_types=1);

namespace App\Shop\Checkout;

use App\Shop\Cart\Line;

/** A way to ship or to pay, as the customer may choose it now. */
final readonly class Method
{
    /** @param list<string> $countries where it goes; empty for everywhere */
    public function __construct(public string $key, public string $kind, public string $name, public string $note, public Line $line, public array $countries = []) {}
}
