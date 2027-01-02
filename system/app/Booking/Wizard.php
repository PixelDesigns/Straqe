<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Booking\Models\Session;
use App\Booking\Models\Staff;
use App\Content\PublicUrls;
use App\Core\Calendar\Moments;
use App\Core\System\Value;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The booking form, one step after the other. The state is in the address
 * (never anything of the customer), so each step is a link: it works without
 * a script, and booking.js only swaps the part that changes.
 */
final class Wizard
{
    public const array PARTS = ['morning', 'afternoon', 'evening'];

    /** What an address may say, in the order of the steps. */
    private const array KEYS = ['only', 'service', 'place', 'who', 'length', 'month', 'day', 'until', 'at', 'session', 'wait'];

    /** Dates of a group shown at once. */
    private const int SESSIONS = 40;

    /** @var array<string, string> */
    private array $q = [];

    private ?Service $service = null;

    private ?Location $location = null;

    private ?Staff $person = null;

    /** @var list<array{string, string, string|null}> name, value, where it can be changed */
    private array $chosen = [];

    public function __construct(
        private readonly Slots $slots,
        private readonly Availability $availability,
        private readonly MonthMarkup $month,
        private readonly Bookings $bookings,
        private readonly BookingSettings $settings,
        private readonly Words $words,
        private readonly PublicUrls $urls,
    ) {}

    /** The form's place on a page that may be stored: the free times are asked for when it is opened. */
    public function start(?string $serviceId): string
    {
        $services = Service::query()->where('enabled', true)->when($serviceId !== null, fn ($all) => $all->whereKey($serviceId))->orderBy('position')->orderBy('id')->get();

        if ($services->isEmpty()) {
            return '';
        }

        $only = $serviceId !== null || $services->count() === 1;
        $url = $this->urls->to('/'.Links::PATH);

        return $only
            ? '<div class="b-bk" data-cms-booking="'.e($url.'?'.http_build_query(['service' => $services[0]->id, 'only' => 1])).'"><p><a class="b-button" href="'.e($url.'?'.http_build_query(['service' => $services[0]->id, 'only' => 1])).'" rel="nofollow">'.e((string) __('booking_public.open')).'</a></p></div>'
            : '<div class="b-bk" data-cms-booking>'.$this->draw([]).'</div>';
    }

    /**
     * The step to take now.
     *
     * @param  array<mixed>  $query
     * @param  array<string, string>  $errors
     * @param  array<string, string>  $old  what was typed
     */
    public function draw(array $query, array $errors = [], array $old = []): string
    {
        $this->q = [];
        $this->chosen = [];

        foreach (self::KEYS as $key) {
            if (is_string($query[$key] ?? null) && preg_match('/^[A-Za-z0-9-]{1,40}$/', $query[$key]) === 1) {
                $this->q[$key] = $query[$key];
            }
        }

        $services = Service::query()->where('enabled', true)->orderBy('position')->orderBy('id')->get();
        $this->service = $services->firstWhere('id', $this->q['service'] ?? '') ?? ($services->count() === 1 ? $services->first() : null);

        if ($this->service === null) {
            return $this->frame('service', $this->pick('service', array_values($services->map(fn (Service $one): array => [$one->id, $one->name(), implode(' · ', array_filter([$this->length($one), $this->words->price($one)])), $one->description(), $one->color])->all())));
        }

        $service = $this->service;
        $this->q['service'] = $service->id;
        $this->chosen[] = [$this->say('fields.service'), $service->name(), isset($this->q['only']) || $services->count() === 1 ? null : $this->link(['service' => null])];
        $step = $this->place($service) ?? $this->who($service) ?? $this->span($service);

        if ($step !== null) {
            return $step;
        }

        if (isset($this->q['wait']) && $this->settings->rules()['wait'] && $service->kind !== 'request') {
            $day = $this->words->day($this->q['wait']);

            if ($day !== null && $day >= CarbonImmutable::now($this->settings->zone())->startOfDay()) {
                $this->chosen[] = [$this->say('fields.day'), Moments::day($day), $this->link(['wait' => null])];

                return $this->frame('wait', '<p>'.$this->say('wait_text').'</p>'.$this->form(true, $errors, $old));
            }
        }

        $when = match ($service->kind) {
            'time' => $this->time($service),
            'days' => $this->days($service),
            'group' => $this->group($service),
            'queue' => $this->queue($service),
            default => null,
        };

        return $when ?? $this->frame('details', $this->form(false, $errors, $old));
    }

    /** What the draw() before this found picked; null while something is missing. */
    public function choice(Request $request): ?Choice
    {
        $service = $this->service;

        if ($service === null) {
            return null;
        }

        $number = fn (string $key, int $most): int => max(1, min($most, $request->integer($key, 1)));
        $day = $this->words->day($this->q['day'] ?? $this->q['wait'] ?? '');
        $at = isset($this->q['at']) && ctype_digit($this->q['at']) ? CarbonImmutable::createFromTimestamp((int) $this->q['at']) : null;
        $wanted = $this->words->day($request->string('wanted_day')->toString());

        return new Choice($service, $this->location?->id, $this->person?->id,
            units: $service->kind === 'days' ? $this->nights() : ($service->kind === 'time' ? $this->units($service) : 1),
            people: $service->kind === 'group' ? $number('people', 50) : 1,
            weeks: $service->kind === 'time' ? $number('weeks', $service->weeks_max) : 1,
            start: match ($service->kind) {
                'time' => $at, 'request' => $wanted, default => $day
            },
            session: $service->kind === 'group' && isset($this->q['session']) ? Session::query()->find($this->q['session']) : null,
            part: in_array($request->input('wanted_part'), self::PARTS, true) ? $request->string('wanted_part')->toString() : null,
        );
    }

    private function place(Service $service): ?string
    {
        $places = $this->slots->locations($service);
        $this->location = $places->firstWhere('id', $this->q['place'] ?? '') ?? ($places->count() === 1 ? $places->first() : null);

        if ($this->location === null && $places->isNotEmpty()) {
            return $this->frame('place', $this->pick('place', array_values($places->map(fn (Location $one): array => [$one->id, $one->name, $one->address, '', ''])->all())));
        }

        if ($this->location !== null) {
            $this->chosen[] = [$this->say('fields.place'), $this->location->name, $places->count() > 1 ? $this->link(['place' => null]) : null];
        }

        return null;
    }

    private function who(Service $service): ?string
    {
        $this->person = null;

        if (! in_array($service->kind, ['time', 'days'], true) || ! $this->settings->rules()['choose_staff']) {
            return null;
        }

        $staff = $this->slots->staff($service, $this->location?->id);
        $this->person = $staff->firstWhere('id', $this->q['who'] ?? '');

        if ($staff->count() < 2) {
            return null;
        }

        if ($this->person === null && ($this->q['who'] ?? '') !== 'any') {
            return $this->frame('who', $this->pick('who', [['any', $this->say('anyone', false), $this->say('anyone_text', false), '', ''], ...array_values($staff->map(fn (Staff $one): array => [$one->id, $one->name, $one->role, '', ''])->all())]));
        }

        $this->chosen[] = [$this->say('fields.staff'), $this->person->name ?? $this->say('anyone', false), $this->link(['who' => null])];

        return null;
    }

    /** How long, when it can be chosen. */
    private function span(Service $service): ?string
    {
        if ($service->kind !== 'time' || ! $service->hasLength()) {
            return null;
        }

        if (! isset($this->q['length']) || ! ctype_digit($this->q['length'])) {
            $lengths = [];

            for ($units = $service->units_min; $units <= $service->units_max; $units++) {
                $lengths[] = [(string) $units, Words::length($service->minutes * $units), $service->price === null ? '' : $this->words->money($service->price * $units), '', ''];
            }

            return $this->frame('length', $this->pick('length', $lengths));
        }

        $this->chosen[] = [$this->say('fields.length'), Words::length($service->minutes * $this->units($service)), $this->link(['length' => null])];

        return null;
    }

    private function time(Service $service): ?string
    {
        $units = $this->units($service);
        $at = isset($this->q['at']) && ctype_digit($this->q['at']) ? $this->slots->at($service, $this->location?->id, $this->person?->id, CarbonImmutable::createFromTimestamp((int) $this->q['at']), $units) : null;

        if ($at !== null) {
            $this->chosen[] = [$this->say('fields.when'), Moments::range($at->start->setTimezone($this->settings->zone()), $at->end->setTimezone($this->settings->zone()), false), $this->link(['at' => null])];

            return null;
        }

        $day = $this->words->day($this->q['day'] ?? '');
        $times = '';

        if ($day !== null) {
            $offers = array_merge([], ...array_values($this->slots->between($service, $this->location?->id, $this->person?->id, $day, 1, $units)));
            $times = '<div class="b-bk-times"><h3 tabindex="-1" data-focus>'.e(Moments::day($day)).'</h3>'.($offers === [] ? '<p>'.$this->say('none_left').'</p>' : '<ul role="list">'.implode('', array_map(
                fn (Offer $offer): string => '<li><a class="b-bk-time" href="'.e($this->link(['at' => (string) $offer->start->getTimestamp()])).'" rel="nofollow">'.e(Moments::time($offer->start)).'</a></li>', $offers)).'</ul>').'</div>';
        }

        return $this->frame('when', (isset($this->q['at']) ? '<p class="b-bk-error" role="alert">'.$this->say('errors.taken').'</p>' : '').'<div class="b-bk-when">'.$this->calendar($service, $units).$times.'</div>');
    }

    private function days(Service $service): ?string
    {
        $first = $this->words->day($this->q['day'] ?? '');
        $until = $this->words->day($this->q['until'] ?? '');

        if ($first === null) {
            return $this->frame('when', '<p>'.$this->say('first_day').'</p>'.$this->calendar($service, 1));
        }

        $units = $this->nights();

        if ($until !== null && $units >= $service->units_min && $units <= $service->units_max && $this->slots->days($service, $this->location?->id, $this->person?->id, $first, $units) !== null) {
            $this->chosen[] = [$this->say('fields.when'), Moments::range($first, $until, true).' ('.trans_choice('booking_public.days', $units, ['count' => $units]).')', $this->link(['day' => null, 'until' => null])];

            return null;
        }

        // The last days it can be until.
        $ends = '';

        for ($units = $service->units_min; $units <= min($service->units_max, 60); $units++) {
            $last = $first->addDays($units - 1);

            if ($this->slots->days($service, $this->location?->id, $this->person?->id, $first, $units) !== null) {
                $ends .= '<li><a class="b-bk-time" href="'.e($this->link(['until' => $last->format('Y-m-d')])).'" rel="nofollow">'.e(Moments::day($last)).' <small>'.e(trans_choice('booking_public.days', $units, ['count' => $units]).($service->price === null ? '' : ' · '.$this->words->money($service->price * $units))).'</small></a></li>';
            }
        }

        return $this->frame('when', '<div class="b-bk-when">'.$this->calendar($service, 1).'<div class="b-bk-times" data-wide><h3 tabindex="-1" data-focus>'.e((string) __('booking_public.until', ['day' => Moments::day($first)])).'</h3>'.($ends === '' ? '<p>'.$this->say('none_left').'</p>' : '<ul role="list">'.$ends.'</ul>').'</div></div>');
    }

    private function group(Service $service): ?string
    {
        $sessions = $this->availability->sessions($service, $this->location?->id, null, CarbonImmutable::now(), $service->horizon_days + 1)->take(self::SESSIONS);
        $picked = $sessions->firstWhere('id', $this->q['session'] ?? '');
        $zone = $this->settings->zone();

        if ($picked !== null && $picked->left() > 0) {
            $this->chosen[] = [$this->say('fields.when'), Moments::range($picked->starts_at->setTimezone($zone), $picked->ends_at->setTimezone($zone), false), $this->link(['session' => null])];

            return null;
        }

        $names = Staff::query()->whereKey($sessions->pluck('staff_id')->filter()->all())->pluck('name', 'id');

        return $this->frame('when', $sessions->isEmpty() ? '<p>'.$this->say('none_sessions').'</p>' : '<ul class="b-bk-list" role="list">'.$sessions->map(function (Session $one) use ($zone, $names): string {
            $left = $one->left();
            $text = '<b>'.e(Moments::range($one->starts_at->setTimezone($zone), $one->ends_at->setTimezone($zone), false)).'</b><span>'.e(implode(' · ', array_filter([Value::string($names[$one->staff_id ?? ''] ?? ''), $left > 0 ? trans_choice('booking_public.places', $left, ['count' => $left]) : $this->say('full_day', false)]))).'</span>';

            return '<li>'.($left > 0 ? '<a class="b-bk-item" href="'.e($this->link(['session' => $one->id])).'" rel="nofollow">'.$text.'</a>' : '<div class="b-bk-item" data-off>'.$text
                .($this->settings->rules()['wait'] ? '<a href="'.e($this->link(['wait' => $one->starts_at->setTimezone($zone)->format('Y-m-d')])).'" rel="nofollow">'.$this->say('wait_link').'</a>' : '').'</div>').'</li>';
        })->implode('').'</ul>');
    }

    private function queue(Service $service): ?string
    {
        $day = $this->words->day($this->q['day'] ?? '');

        if ($day !== null && $this->availability->isFree($service, $this->location?->id, null, $day)) {
            $this->chosen[] = [$this->say('fields.day'), Moments::day($day), $this->link(['day' => null])];

            return null;
        }

        return $this->frame('when', '<p>'.$this->say('queue_text').'</p>'.$this->calendar($service, 1));
    }

    private function calendar(Service $service, int $length): string
    {
        return $this->month->draw($service, $this->location?->id, $this->person?->id, $this->q['month'] ?? (isset($this->q['day']) ? substr($this->q['day'], 0, 7) : null), $this->link(...), ['length' => $length, 'picked' => $this->q['day'] ?? '', 'wait' => $this->settings->rules()['wait']]);
    }

    /**
     * Who books: the only part that is sent, not linked.
     *
     * @param  array<string, string>  $errors
     * @param  array<string, string>  $old
     */
    private function form(bool $wait, array $errors, array $old): string
    {
        $service = $this->service;
        $rules = $this->settings->rules();
        $field = function (string $key, string $input, bool $required) use ($errors): string {
            $error = $errors[$key] ?? '';

            return '<div class="b-bk-field"><label class="b-form-label" for="bk-'.$key.'">'.$this->say("fields.{$key}").($required ? ' <span aria-hidden="true">*</span>' : ' <small>('.$this->say('optional').')</small>').'</label>'
                .str_replace('%s', 'id="bk-'.$key.'" name="'.$key.'" class="b-form-input"'.($required ? ' required' : '').($error === '' ? '' : ' aria-invalid="true" aria-describedby="bk-'.$key.'-error"'), $input)
                .($error === '' ? '' : '<p class="b-bk-error" id="bk-'.$key.'-error">'.e($error).'</p>').'</div>';
        };
        $value = fn (string $key): string => 'value="'.e($old[$key] ?? '').'"';
        $html = '<form class="b-bk-form" method="post" action="'.e($this->link([])).'" data-cms-lead novalidate><input type="hidden" name="_elapsed" value="">'
            .'<div class="b-bk-hidden" aria-hidden="true"><label>'.e((string) __('booking_public.trap')).'<input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>'
            .(isset($errors['form']) ? '<p class="b-bk-error" role="alert">'.e($errors['form']).'</p>' : ($errors === [] ? '' : '<p class="b-bk-error" role="alert">'.$this->say('errors.invalid').'</p>'));

        if (! $wait && $service?->kind === 'request') {
            $today = CarbonImmutable::now($this->settings->zone());
            $html .= $field('wanted_day', '<input type="date" min="'.$today->format('Y-m-d').'" max="'.$today->addDays($service->horizon_days)->format('Y-m-d').'" %s '.$value('wanted_day').'>', false)
                .$field('wanted_part', '<select %s><option value="">'.$this->say('any_time').'</option>'.implode('', array_map(fn (string $part): string => '<option value="'.$part.'"'.(($old['wanted_part'] ?? '') === $part ? ' selected' : '').'>'.$this->say("parts.{$part}").'</option>', self::PARTS)).'</select>', false);
        }

        if (! $wait && $service?->kind === 'group' && $service->capacity > 1) {
            $html .= $field('people', '<input type="number" min="1" max="50" %s value="'.e($old['people'] ?? '1').'">', true);
        }

        if (! $wait && $service?->kind === 'time' && $service->weeks_max > 1) {
            $options = '';

            for ($weeks = 1; $weeks <= $service->weeks_max; $weeks++) {
                $options .= '<option value="'.$weeks.'"'.(($old['weeks'] ?? '1') === (string) $weeks ? ' selected' : '').'>'.e($weeks === 1 ? $this->say('once', false) : trans_choice('booking_public.weeks', $weeks, ['count' => $weeks])).'</option>';
            }

            $html .= $field('weeks', "<select %s>{$options}</select>", true);
        }

        $html .= $field('name', '<input type="text" maxlength="160" autocomplete="name" %s '.$value('name').'>', true)
            .$field('email', '<input type="email" maxlength="190" autocomplete="email" %s '.$value('email').'>', true);

        if (! $wait) {
            $html .= ($rules['phone'] === 'hidden' ? '' : $field('phone', '<input type="tel" maxlength="60" autocomplete="tel" %s '.$value('phone').'>', $rules['phone'] === 'required'))
                .$field('note', '<textarea rows="4" maxlength="2000" %s>'.e($old['note'] ?? '').'</textarea>', $service?->kind === 'request');
        }

        $due = ! $wait && $service !== null && $service->kind !== 'request' ? $this->bookings->due($service, $service->total($service->kind === 'days' ? $this->nights() : $this->units($service), 1, 1) ?? 0) : 0;
        $ways = $due > 0 ? $this->settings->gateways() : [];

        if ($ways !== []) {
            $html .= '<fieldset class="b-bk-field"><legend class="b-form-label">'.$this->say($service->payment === 'full' ? 'pay_full' : 'pay_deposit').'</legend>'.implode('', array_map(
                fn (string $way, int $index): string => '<label class="b-bk-way"><input type="radio" name="gateway" value="'.$way.'"'.(($old['gateway'] ?? $ways[0]) === $way ? ' checked' : '').'> '.e((string) __("payments_public.gateways.{$way}")).'</label>', $ways, array_keys($ways)))
                .($service->approval ? '<p><small>'.$this->say('pay_later').'</small></p>' : '').'</fieldset>';
        }

        $privacy = $this->urls->page('consent.privacy_page');
        $costs = ! $wait && $service?->kind !== 'request' && ($service->price ?? 0) > 0;

        return $html.'<p class="b-bk-small">'.$this->say($wait ? 'privacy_wait' : 'privacy').($privacy === null ? '' : ' <a href="'.e($privacy).'" target="_blank" rel="noopener">'.$this->say('privacy_link').'</a>').'</p>'
            .'<button class="b-button" type="submit"'.($wait ? ' name="join" value="1"' : '').'>'.$this->say(match (true) {
                $wait => 'button_wait',
                $service?->kind === 'request' => 'button_request',
                // The law asks for these words when it has to be paid.
                $costs => 'button_paid',
                default => 'button',
            }).'</button></form>';
    }

    /** @param list<array{string, string, string, string, string}> $items value, name, note, text, colour */
    private function pick(string $key, array $items): string
    {
        return $items === [] ? '<p>'.$this->say('nothing').'</p>' : '<ul class="b-bk-list" role="list">'.implode('', array_map(
            fn (array $item): string => '<li><a class="b-bk-item" href="'.e($this->link([$key => $item[0]])).'" rel="nofollow"'.(preg_match('/^#[0-9a-f]{6}$/i', $item[4]) === 1 ? ' style="--bk-color:'.$item[4].'"' : '').'><b>'.e($item[1]).'</b>'
                .($item[2] === '' ? '' : '<span>'.e($item[2]).'</span>').($item[3] === '' ? '' : '<small>'.e($item[3]).'</small>').'</a></li>', $items)).'</ul>';
    }

    private function frame(string $step, string $html): string
    {
        $total = $this->total();

        return '<div class="b-bk-frame" data-step="'.$step.'">'
            .($this->chosen === [] ? '' : '<div class="b-bk-chosen"><dl>'.implode('', array_map(fn (array $one): string => '<div><dt>'.$one[0].'</dt><dd>'.e($one[1]).($one[2] === null ? '' : ' <a href="'.e($one[2]).'" rel="nofollow" aria-label="'.e((string) __('booking_public.change_label', ['name' => html_entity_decode($one[0])])).'">'.$this->say('change').'</a>').'</dd></div>', $this->chosen))
                .($total === '' ? '' : '<div class="b-bk-total"><dt>'.$this->say('fields.price').'</dt><dd>'.e($total).'</dd></div>').'</dl></div>')
            .'<div class="b-bk-step"><h2 tabindex="-1" data-focus>'.$this->say("steps.{$step}").'</h2>'.$html.'</div></div>';
    }

    private function total(): string
    {
        $service = $this->service;

        if ($service === null) {
            return '';
        }

        $units = $service->kind === 'days' ? $this->nights() : (isset($this->q['length']) || ! $service->hasLength() ? $this->units($service) : 0);

        return $service->price === null || $service->price === 0 || $service->kind === 'group' || $units === 0 ? $this->words->price($service) : $this->words->money($service->price * $units);
    }

    private function units(Service $service): int
    {
        return $service->hasLength() ? max($service->units_min, min($service->units_max, (int) ($this->q['length'] ?? $service->units_min))) : 1;
    }

    /** The days from the first to the last; 0 while they are not both there. */
    private function nights(): int
    {
        [$first, $until] = [$this->words->day($this->q['day'] ?? ''), $this->words->day($this->q['until'] ?? '')];

        return $first === null || $until === null || $until < $first ? 0 : (int) round($first->diffInDays($until)) + 1;
    }

    private function length(Service $service): string
    {
        return match (true) {
            $service->kind === 'group', $service->kind === 'time' && ! $service->hasLength() => Words::length($service->minutes),
            default => '',
        };
    }

    /** @param array<string, string|null> $changes a step changed takes back those after it */
    private function link(array $changes): string
    {
        $q = $this->q;

        foreach ($changes as $key => $value) {
            if (in_array($key, ['service', 'place', 'who', 'length'], true)) {
                $q = array_intersect_key($q, array_flip(array_slice(self::KEYS, 0, (int) array_search($key, self::KEYS, true))));
            }

            if ($key === 'day') {
                unset($q['until']);
                $q = isset($changes['wait']) ? $q : array_diff_key($q, ['wait' => 1]);
            }

            if ($value === null) {
                unset($q[$key]);
            } else {
                $q[$key] = $value;
            }
        }

        return $this->urls->to('/'.Links::PATH).($q === [] ? '' : '?'.http_build_query($q));
    }

    private function say(string $key, bool $escape = true): string
    {
        $text = (string) __("booking_public.{$key}");

        return $escape ? e($text) : $text;
    }
}
