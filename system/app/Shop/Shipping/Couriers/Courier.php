<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierException;

/** A carrier that takes parcels through its own system (D-155). */
interface Courier
{
    /** Everything its contract gives is filled in. */
    public function isReady(): bool;

    /**
     * Registers one parcel. A carrier that gives the label in a second step
     * leaves it out: it is a LabelledLater.
     *
     * @throws CourierException
     */
    public function send(Consignment $consignment): Sent;
}
