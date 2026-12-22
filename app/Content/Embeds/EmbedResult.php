<?php

declare(strict_types=1);

namespace App\Content\Embeds;

/** What a send ended in: done (maybe going elsewhere) or the errors to show. */
final readonly class EmbedResult
{
    /**
     * @param  array<string, string>  $errors  by field
     * @param  array<string, mixed>  $old  what was sent, to fill in again
     */
    public function __construct(
        public bool $ok,
        public string $message = '',
        public ?string $redirect = null,
        public array $errors = [],
        public array $old = [],
        public int $status = 200,
    ) {}
}
