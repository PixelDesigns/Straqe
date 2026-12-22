<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use RuntimeException;

/** The provider said no, or could not be reached. The message is for the shop, never for the customer. */
final class InvoiceException extends RuntimeException
{
    /**
     * @param  bool  $isUncertain  the request went out and no answer came: the document may have been made
     * @param  string  $providerCode  the provider's own code of the error
     */
    public function __construct(string $message, public readonly bool $isUncertain = false, public readonly string $providerCode = '', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
