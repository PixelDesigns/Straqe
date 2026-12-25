<?php

declare(strict_types=1);

namespace App\Events;

/** Somebody who speaks in a program, as the page shows them. */
final readonly class Speaker
{
    /** @param array{url: string, alt: string, width: int|null, height: int|null, srcset: string}|null $photo */
    public function __construct(public string $id, public string $name, public string $role, public string $company, public string $about, public string $website, public ?array $photo) {}

    /** The letters shown without a photo. */
    public function initials(): string
    {
        $words = preg_split('/[\s-]+/u', $this->name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return mb_strtoupper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), count($words) > 2 ? [$words[0], $words[count($words) - 1]] : $words)));
    }
}
