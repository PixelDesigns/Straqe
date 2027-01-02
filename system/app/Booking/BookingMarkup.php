<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Booking\Models\DayOff;
use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Booking\Models\Session;
use App\Content\PublicUrls;
use App\Core\Calendar\Moments;
use Carbon\CarbonImmutable;

/** What the pages show of the bookings besides the form: opening hours, the free days, what comes next. Never who booked. */
final readonly class BookingMarkup
{
    /** Days off are told so many days ahead. */
    private const int AHEAD = 30;

    public function __construct(private BookingSettings $settings, private Slots $slots, private MonthMarkup $month, private PublicUrls $urls) {}

    public static function css(string $element): string
    {
        return trim((string) file_get_contents(resource_path("builder/elements/{$element}/style.css")));
    }

    /** The week, today marked and "open now" told by the script: the page may be a stored one. */
    public function hours(?Location $location): string
    {
        $zone = $this->settings->zone();
        $today = CarbonImmutable::now($zone)->startOfDay();
        $week = $location?->hours === null ? $this->settings->hours() : Hours::clean($location->hours);
        $rows = '';

        foreach (Hours::DAYS as $index => $key) {
            $name = CarbonImmutable::parse('2024-01-01')->addDays($index)->settings(['locale' => app()->getLocale()])->isoFormat('dddd');
            $rows .= '<tr data-day="'.($index + 1).'"><th scope="row">'.e($name).'</th><td>'.(isset($week[$key]) ? implode('<br>', array_map(fn (array $part): string => e(self::clock($part[0]).'–'.self::clock($part[1])), $week[$key])) : $this->say('closed')).'</td></tr>';
        }

        // The next two weeks as moments, so the script knows about the days off and the changing of the clock.
        $open = [];

        for ($day = $today, $n = 0; $n < 14; $day = $day->addDay(), $n++) {
            foreach ($this->slots->open($day, null, null, $location) as [$from, $to]) {
                $open[] = [Hours::at($day, $from)->getTimestamp(), Hours::at($day, $to)->getTimestamp(), $to];
            }
        }

        $off = DayOff::query()->whereNull('staff_id')->where(fn ($some) => $some->whereNull('location_id')->when($location !== null, fn ($more) => $more->orWhere('location_id', $location?->id)))
            ->where('last', '>=', $today->format('Y-m-d'))->where('first', '<=', $today->addDays(self::AHEAD)->format('Y-m-d'))->orderBy('first')->limit(6)->get();

        return '<div class="b-bk-hours" data-open="'.e((string) json_encode($open)).'" data-zone="'.e($zone).'" data-now="'.$this->say('open_now').'" data-shut="'.$this->say('closed_now').'">'
            .'<p class="b-bk-now" hidden></p><table><caption class="b-bk-hidden">'.$this->say('hours_title').($location === null ? '' : ' – '.e($location->name)).'</caption><tbody>'.$rows.'</tbody></table>'
            .($off->isEmpty() ? '' : '<p class="b-bk-off"><b>'.$this->say('days_off').'</b></p><ul>'.$off->map(fn (DayOff $one): string => '<li>'.e(Moments::range(CarbonImmutable::parse($one->first->format('Y-m-d'), $zone), CarbonImmutable::parse($one->last->format('Y-m-d'), $zone), true).($one->name === '' ? '' : ' – '.$one->name)).'</li>')->implode('').'</ul>').'</div>';
    }

    /** The place of a part that has to be fresh on a stored page: the script asks for it. */
    public function later(string $path, string $link, string $text): string
    {
        return '<div class="b-bk" data-cms-booking="'.e($this->urls->to('/'.Links::PATH.'/'.$path)).'"><p><a href="'.e($this->urls->to('/'.Links::PATH).$link).'" rel="nofollow">'.e($text).'</a></p></div>';
    }

    /** The free and full days of a service; a free one leads to the form. */
    public function free(Service $service, ?string $month): string
    {
        $places = $this->slots->locations($service);
        $link = fn (array $parts): string => array_key_exists('month', $parts)
            ? $this->urls->to('/'.Links::PATH.'/naptar').'?'.http_build_query(['service' => $service->id, 'month' => $parts['month']])
            : $this->urls->to('/'.Links::PATH).'?'.http_build_query(array_filter(['service' => $service->id, ...$parts]));

        return '<div class="b-bk-free"><p class="b-bk-free-name"><b>'.e($service->name()).'</b></p>'.$this->month->draw($service, $places->count() === 1 ? $places->first()?->id : null, null, $month, $link, ['length' => $service->kind === 'time' ? $service->units_min : 1])
            .'<p class="b-bk-legend"><span data-state="free">'.$this->say('free_day').'</span> <span data-state="full">'.$this->say('full_day').'</span></p></div>';
    }

    /** How busy today is and what comes next: the service and its time only. */
    public function next(): string
    {
        $zone = $this->settings->zone();
        $today = CarbonImmutable::now($zone)->startOfDay();
        $bookings = Booking::query()->with('service')->where('status', 'confirmed')->whereNull('session_id')->whereIn('kind', ['time', 'days'])->where('ends_at', '>', now())->orderBy('starts_at')->limit(5)->get();
        $sessions = Session::query()->where('cancelled', false)->where('ends_at', '>', now())->orderBy('starts_at')->limit(5)->get();
        $services = Service::query()->whereKey($sessions->pluck('service_id')->all())->get();
        $rows = [
            ...$bookings->map(fn (Booking $one): array => [$one->starts_at, $one->service?->name() ?? $one->service_name, $one->service->color ?? '', $one->kind === 'days'])->all(),
            ...$sessions->map(fn (Session $one): array => [$one->starts_at, $services->firstWhere('id', $one->service_id)?->name() ?? '', $services->firstWhere('id', $one->service_id)->color ?? '', false])->all(),
        ];
        usort($rows, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $count = Booking::query()->whereIn('status', ['confirmed', 'completed'])->where('starts_at', '>=', $today->utc())->where('starts_at', '<', $today->addDay()->utc())->count();

        return '<div class="b-bk-next"><p class="b-bk-today"><b>'.e(Moments::day($today)).'</b><br>'.e(trans_choice('booking_public.today_count', $count, ['count' => $count])).'</p>'
            .($rows === [] ? '<p>'.$this->say('none_next').'</p>' : '<ul role="list">'.implode('', array_map(function (array $row) use ($zone): string {
                $start = CarbonImmutable::instance($row[0] ?? now())->setTimezone($zone);

                return '<li'.(preg_match('/^#[0-9a-f]{6}$/i', $row[2]) === 1 ? ' style="--bk-color:'.$row[2].'"' : '').'><b>'.e($row[1]).'</b> <span>'.e(Moments::range($start, null, $row[3])).'</span></li>';
            }, array_slice($rows, 0, 5))).'</ul>').'</div>';
    }

    private static function clock(string $time): string
    {
        return $time[0] === '0' ? substr($time, 1) : $time;
    }

    private function say(string $key): string
    {
        return e((string) __("booking_public.{$key}"));
    }
}
