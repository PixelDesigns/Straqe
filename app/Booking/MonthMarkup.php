<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Service;
use App\Core\Calendar\Moments;
use Carbon\CarbonImmutable;
use Closure;

/** A month of days to pick from: for the form and for the public calendar. */
final readonly class MonthMarkup
{
    public function __construct(private Availability $availability, private BookingSettings $settings) {}

    /**
     * @param  Closure(array<string, string|null>): string  $link  the address with these parts changed
     * @param  array{length?: int, picked?: string, without?: string|null, wait?: bool}  $with
     */
    public function draw(Service $service, ?string $locationId, ?string $staffId, ?string $month, Closure $link, array $with = []): string
    {
        $today = CarbonImmutable::now($this->settings->zone())->startOfDay();
        $first = $month !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? CarbonImmutable::parse("{$month}-01", $this->settings->zone()) : null;
        $end = $today->addDays($service->horizon_days);
        $asked = $first !== null;
        $first = ($first ?? $today->startOfMonth())->max($today->startOfMonth())->min($end->startOfMonth());
        $days = $this->month($service, $locationId, $staffId, $first, $with);

        // Nobody has to turn over a month with nothing in it.
        for ($tries = 0; ! $asked && $tries < 3 && ! in_array(Availability::FREE, $days, true) && $first->addMonth() <= $end; $tries++) {
            $first = $first->addMonth();
            $days = $this->month($service, $locationId, $staffId, $first, $with);
        }

        $name = $first->settings(['locale' => app()->getLocale()])->isoFormat((string) __('booking_public.month'));
        $turn = fn (CarbonImmutable $to, string $sign, string $key, bool $can): string => $can
            ? '<a class="b-bk-turn" href="'.e($link(['month' => $to->format('Y-m'), 'day' => null, 'at' => null])).'" rel="nofollow" aria-label="'.e((string) __("booking_public.{$key}")).'">'.$sign.'</a>'
            : '<span class="b-bk-turn" aria-hidden="true">'.$sign.'</span>';
        $html = '<div class="b-bk-month"><div class="b-bk-month-head">'.$turn($first->subMonth(), '←', 'prev_month', $first > $today->startOfMonth()).'<p class="b-bk-month-name" aria-live="polite">'.e($name).'</p>'
            .$turn($first->addMonth(), '→', 'next_month', $first->addMonth() <= $end).'</div><table aria-label="'.e($name).'"><thead><tr>';

        for ($day = CarbonImmutable::parse('2024-01-01'), $n = 0; $n < 7; $day = $day->addDay(), $n++) {
            $local = $day->settings(['locale' => app()->getLocale()]);
            $html .= '<th scope="col" abbr="'.e($local->isoFormat('dddd')).'">'.e($local->isoFormat('dd')).'</th>';
        }

        $html .= '</tr></thead><tbody><tr>'.str_repeat('<td></td>', $first->dayOfWeekIso - 1);

        foreach (array_keys($days) as $index => $date) {
            $day = $first->addDays($index);
            $html .= ($index > 0 && $day->dayOfWeekIso === 1 ? '</tr><tr>' : '').'<td>'.$this->day($day, $days[$date], $link, $with).'</td>';
        }

        return $html.str_repeat('<td></td>', 7 - $first->endOfMonth()->dayOfWeekIso).'</tr></tbody></table></div>';
    }

    /**
     * @param  Closure(array<string, string|null>): string  $link
     * @param  array{length?: int, picked?: string, without?: string|null, wait?: bool}  $with
     */
    private function day(CarbonImmutable $day, string $state, Closure $link, array $with): string
    {
        $date = $day->format('Y-m-d');
        $name = e(Moments::day($day));

        return match (true) {
            $state === Availability::FREE => '<a class="b-bk-day" data-state="free" href="'.e($link(['day' => $date, 'at' => null])).'" rel="nofollow"'.(($with['picked'] ?? '') === $date ? ' aria-current="date"' : '').' aria-label="'.$name.' – '.e((string) __('booking_public.free_day')).'">'.$day->day.'</a>',
            $state === Availability::FULL && ($with['wait'] ?? false) => '<a class="b-bk-day" data-state="full" href="'.e($link(['wait' => $date, 'day' => null, 'at' => null])).'" rel="nofollow" aria-label="'.$name.' – '.e((string) __('booking_public.full_wait')).'">'.$day->day.'</a>',
            $state === Availability::FULL => '<span class="b-bk-day" data-state="full"><span aria-hidden="true">'.$day->day.'</span><span class="b-bk-hidden">'.$name.' – '.e((string) __('booking_public.full_day')).'</span></span>',
            default => '<span class="b-bk-day" data-state="closed">'.$day->day.'</span>',
        };
    }

    /**
     * @param  array{length?: int, picked?: string, without?: string|null, wait?: bool}  $with
     * @return array<string, string>
     */
    private function month(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $first, array $with): array
    {
        return $this->availability->days($service, $locationId, $staffId, $first, $first->daysInMonth, $with['length'] ?? 1, $with['without'] ?? null);
    }
}
