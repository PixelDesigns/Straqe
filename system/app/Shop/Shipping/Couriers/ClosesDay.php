<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierException;

/** At the end of the day the list of its parcels has to be closed: it takes them with that. */
interface ClosesDay extends Courier
{
    /**
     * @return string the list, a PDF
     *
     * @throws CourierException
     */
    public function close(): string;
}
