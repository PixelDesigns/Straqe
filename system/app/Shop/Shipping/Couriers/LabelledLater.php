<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierException;

/** Its label is asked for with the number of the parcel, as often as it is needed. */
interface LabelledLater extends Courier
{
    /**
     * @return string the PDF
     *
     * @throws CourierException
     */
    public function label(string $reference): string;
}
