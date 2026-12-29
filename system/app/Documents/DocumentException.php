<?php

declare(strict_types=1);

namespace App\Documents;

use RuntimeException;

/** Something the editor has to know, in the language of the admin. */
class DocumentException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public static function because(string $reason, array $values = []): self
    {
        return new self((string) __("documents.errors.{$reason}", $values));
    }
}
