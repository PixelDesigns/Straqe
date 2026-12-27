<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use RuntimeException;

/** What a carrier's system said, for the staff of the shop. */
final class CourierException extends RuntimeException {}
