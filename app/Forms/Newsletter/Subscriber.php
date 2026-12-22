<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

/** Who signs up: what every newsletter service takes. */
final readonly class Subscriber
{
    public function __construct(
        public string $email,
        public string $firstName = '',
        public string $lastName = '',
    ) {}
}
