<?php

declare(strict_types=1);

namespace App\Media;

use RuntimeException;

/** A refusal the user should read. The message comes from lang/hu/media.php. */
final class MediaException extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(__("media.errors.{$reason}", $replace));
    }
}
