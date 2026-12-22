<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

use RuntimeException;

/** A newsletter service said no; the message is the service's own, for the admin. */
final class NewsletterException extends RuntimeException {}
