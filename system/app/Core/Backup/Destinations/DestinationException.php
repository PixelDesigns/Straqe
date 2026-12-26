<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

use RuntimeException;

/** Why a copy could not go, in the admin's language; the server's own words may follow. */
final class DestinationException extends RuntimeException
{
    /** @param  bool  $transient  worth trying again by itself in a minute: the network, a busy server */
    public function __construct(string $message, public readonly bool $transient = false)
    {
        parent::__construct($message);
    }

    public static function because(string $reason, string $detail = '', bool $transient = false): self
    {
        $detail = trim((string) preg_replace('/\s+/', ' ', strip_tags($detail)));

        return new self((string) __('core.backups.remote_errors.'.$reason).($detail === '' ? '' : ' ('.mb_substr($detail, 0, 200).')'), $transient);
    }
}
