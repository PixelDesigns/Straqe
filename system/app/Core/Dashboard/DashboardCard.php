<?php

declare(strict_types=1);

namespace App\Core\Dashboard;

use JsonSerializable;

/** One figure on the dashboard, with a few lines under it. */
final readonly class DashboardCard implements JsonSerializable
{
    /**
     * @param  string  $icon  key in resources/js/lib/icons.ts
     * @param  string  $value  the figure itself, written out
     * @param  string  $note  what the figure counts
     * @param  string  $url  where it leads, inside the admin
     * @param  list<array{label: string, value: string, url?: string}>  $lines
     */
    public function __construct(
        public string $title,
        public string $icon,
        public string $value,
        public string $note,
        public string $url,
        public array $lines = [],
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['title' => $this->title, 'icon' => $this->icon, 'value' => $this->value, 'note' => $this->note, 'url' => $this->url, 'lines' => $this->lines];
    }
}
