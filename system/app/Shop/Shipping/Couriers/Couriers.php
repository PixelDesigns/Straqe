<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use Illuminate\Contracts\Container\Container;

final readonly class Couriers
{
    /** @var array<string, class-string<Courier>> */
    public const array ALL = ['foxpost' => Foxpost::class, 'gls' => Gls::class, 'packeta' => Packeta::class, 'mpl' => Mpl::class, 'dpd' => Dpd::class, 'dhl' => DhlExpress::class, 'ups' => Ups::class, 'expressone' => ExpressOne::class];

    public function __construct(private Container $container) {}

    public function get(string $key): ?Courier
    {
        return isset(self::ALL[$key]) ? $this->container->make(self::ALL[$key]) : null;
    }

    /** @return list<string> those whose day has to be closed */
    public function closing(): array
    {
        return array_values(array_filter($this->ready(), fn (string $key): bool => $this->get($key) instanceof ClosesDay));
    }

    /** @return list<string> those that can take a parcel now */
    public function ready(): array
    {
        return array_values(array_filter(array_keys(self::ALL), fn (string $key): bool => $this->get($key)?->isReady() === true));
    }
}
