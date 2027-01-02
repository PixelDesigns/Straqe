<?php

declare(strict_types=1);

namespace App\Events;

use App\Core\System\Value;
use Carbon\CarbonImmutable;

/**
 * The days a recurring event is held on. Counted in the time zone of the
 * site: a talk at six stays at six when the clocks change.
 */
final readonly class Recurrence
{
    public const array WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** Steps looked at: more than two years of days, whatever was typed. */
    private const int STEPS = 5000;

    /** @param list<int> $weekdays 0 is Monday */
    public function __construct(private string $every, private int $interval, private array $weekdays, private ?string $until) {}

    /** @param array<mixed> $fields of the "repeat" group */
    public static function of(array $fields): self
    {
        $every = $fields['every'] ?? null;
        $days = array_keys(array_intersect(self::WEEKDAYS, Value::strings($fields['weekdays'] ?? null)));

        return new self(is_string($every) ? $every : 'never', max(1, min(52, (int) (is_numeric($fields['interval'] ?? null) ? $fields['interval'] : 1))), $days,
            is_string($fields['until'] ?? null) ? $fields['until'] : null);
    }

    /**
     * The starts between two moments, the first one always among them when it is in reach.
     *
     * @return list<CarbonImmutable>
     */
    public function starts(CarbonImmutable $first, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! in_array($this->every, ['day', 'week', 'month', 'month_weekday', 'year'], true)) {
            return [$first];
        }

        $found = [];
        $reach = $this->reach($first, $from);

        for ($step = $reach; $step < $reach + self::STEPS; $step++) {
            foreach ($this->at($first, $step * $this->interval) as $start) {
                if ($start->gt($to) || ($this->until !== null && $start->format('Y-m-d') > $this->until)) {
                    return $found;
                }

                if ($start->gte($first) && $start->gte($from)) {
                    $found[] = $start;
                }
            }
        }

        return $found;
    }

    /** A step not later than the moment: an old daily event is not counted from its beginning. */
    private function reach(CarbonImmutable $first, CarbonImmutable $from): int
    {
        $days = max(0, (int) $first->diffInDays($from) - 1);
        $longest = ['day' => 1, 'week' => 7, 'month' => 31, 'month_weekday' => 31, 'year' => 366][$this->every] ?? 1;

        return max(0, intdiv($days, $longest * $this->interval) - 1);
    }

    /** @return list<CarbonImmutable> */
    private function at(CarbonImmutable $first, int $units): array
    {
        return match ($this->every) {
            'day' => [$first->addDays($units)],
            'week' => array_map(fn (int $day): CarbonImmutable => $first->subDays($first->dayOfWeekIso - 1)->addDays($units * 7 + $day), $this->weekdays === [] ? [$first->dayOfWeekIso - 1] : $this->weekdays),
            // The 31st is the last day of a shorter month.
            'month' => [$first->addMonthsNoOverflow($units)],
            'month_weekday' => [$this->sameWeekday($first, $units)],
            default => [$first->addYearsNoOverflow($units)],
        };
    }

    /** The first Monday, the second Tuesday; what is in the fifth week is the last of its month. */
    private function sameWeekday(CarbonImmutable $first, int $months): CarbonImmutable
    {
        $nth = intdiv($first->day - 1, 7);
        $month = $first->startOfMonth()->addMonths($months);

        if ($nth === 4) {
            $last = $month->endOfMonth();
            $day = $last->subDays(($last->dayOfWeekIso - $first->dayOfWeekIso + 7) % 7);
        } else {
            $day = $month->addDays(($first->dayOfWeekIso - $month->dayOfWeekIso + 7) % 7 + $nth * 7);
        }

        return $first->setDate($day->year, $day->month, $day->day);
    }
}
