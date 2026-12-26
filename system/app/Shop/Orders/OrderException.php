<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use RuntimeException;

/** Something the person has to be told; the message is translated. */
final class OrderException extends RuntimeException {}
