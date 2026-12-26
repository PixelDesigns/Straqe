<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use Illuminate\Contracts\Container\Container;

final readonly class Invoicers
{
    /** @var array<string, class-string<Invoicer>> */
    public const array ALL = ['szamlazz' => Szamlazz::class, 'billingo' => Billingo::class];

    public function __construct(private Container $container) {}

    public function get(string $key): ?Invoicer
    {
        return isset(self::ALL[$key]) ? $this->container->make(self::ALL[$key]) : null;
    }
}
