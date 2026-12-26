<?php

declare(strict_types=1);

namespace App\Core\Analytics;

use RuntimeException;

/** Something went wrong with Google Analytics; the message is for the admin, in Hungarian. */
final class AnalyticsException extends RuntimeException {}
