<?php

declare(strict_types=1);

namespace App\Content;

use RuntimeException;

/** Something the user asked for is not possible. The message is translated. */
final class ContentException extends RuntimeException
{
    /** @param array<string, string> $replace */
    public static function because(string $key, array $replace = []): self
    {
        return new self(__("content.errors.{$key}", $replace));
    }
}
