<?php

declare(strict_types=1);

namespace App\Core\Settings;

/** Settings were saved; e.g. the page cache empties itself. */
final readonly class SettingsChanged
{
    /** @param list<string> $keys */
    public function __construct(public array $keys) {}
}
