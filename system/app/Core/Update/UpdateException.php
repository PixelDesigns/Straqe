<?php

declare(strict_types=1);

namespace App\Core\Update;

use RuntimeException;

/** Its message is translated and can be shown to the user. */
final class UpdateException extends RuntimeException
{
    /** @param array<string, string> $replace */
    public static function because(string $key, array $replace = []): self
    {
        return new self(__("update.errors.{$key}", $replace));
    }
}
