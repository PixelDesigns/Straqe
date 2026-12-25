<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Locales;
use App\Core\Calendar\Moments;
use App\Core\Dashboard\DashboardCard;

/** The next events on the dashboard, the one on now first. */
final readonly class EventsCard
{
    public function __construct(private Occurrences $occurrences, private Locales $locales) {}

    public function card(): ?DashboardCard
    {
        $next = $this->occurrences->listed('upcoming', $this->locales->default(), limit: 100)->reject(fn (Occurrence $one): bool => $one->cancelled || $one->entry === null)->values();

        if ($next->isEmpty()) {
            return null;
        }

        return new DashboardCard((string) __('events.card.title'), 'calendar', (string) $next->where('starts_at', '<', now()->addDays(30))->count(), (string) __('events.card.note'), route('content.index', Occurrences::TYPE, false),
            array_values($next->take(3)->map(function (Occurrence $one): array {
                $start = $one->starts_at->setTimezone($this->occurrences->zone());

                return [
                    'label' => (string) $one->entry?->title,
                    'value' => $one->starts_at->isPast() ? (string) __('events.card.now') : Moments::short($start, $one->all_day),
                    'url' => route('content.edit', [Occurrences::TYPE, $one->entry_id], false),
                ];
            })->all()));
    }
}
