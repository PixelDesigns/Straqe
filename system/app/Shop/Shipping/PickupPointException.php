<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use RuntimeException;

/** A carrier could not be asked about its points. */
final class PickupPointException extends RuntimeException {}
