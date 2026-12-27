<?php

declare(strict_types=1);

namespace App\Core\Payments;

/** A provider that has to be told once, with the key itself, where its notifications go: nobody has to set it by hand. */
interface Subscribes
{
    /**
     * Asked again with the same address it changes nothing.
     *
     * @throws PaymentException also when the key is not good
     */
    public function subscribe(string $url): void;
}
