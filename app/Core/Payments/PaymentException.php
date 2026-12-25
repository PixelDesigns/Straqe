<?php

declare(strict_types=1);

namespace App\Core\Payments;

use RuntimeException;

/** The provider said no, or did not answer. The message is for the shop, never for the customer. */
final class PaymentException extends RuntimeException {}
