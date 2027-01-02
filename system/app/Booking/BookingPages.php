<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Mail\PortalLetter;
use App\Booking\Models\Booking;
use App\Booking\Models\Service;
use App\Content\Locales;
use App\Content\PublicUrls;
use App\Content\Views\ModulePage;
use App\Core\Calendar\Calendar;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Core\Http\SiteUrl;
use App\Core\Leads\LeadSources;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\Payments\PaymentException;
use App\Core\Payments\Payments;
use App\Core\Privacy\EmailMatch;
use App\Core\System\Value;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Everything under "/foglalas": the form, the page of a booking, a customer's own list. */
final readonly class BookingPages
{
    /** Sends of the form from one visitor in an hour. */
    public const int PER_HOUR = 12;

    /** Faster than this only a robot fills it in. */
    private const int MIN_MILLISECONDS = 2000;

    private const int PORTAL_MINUTES = 30;

    private const string OWN = 'sajat';

    public function __construct(
        private Wizard $wizard,
        private Bookings $bookings,
        private Waits $waits,
        private Links $links,
        private Words $words,
        private BookingMarkup $markup,
        private BookingSettings $settings,
        private BookingFeed $feed,
        private Payments $payments,
        private Gateways $gateways,
        private MonthMarkup $month,
        private PublicUrls $urls,
        private Locales $locales,
        private LeadSources $leads,
    ) {}

    public function show(Request $request, string $rest): ModulePage|Response|null
    {
        [$first, $second] = [...explode('/', $rest, 2), ''];

        return match (true) {
            $rest === '' => $request->isMethod('POST') ? $this->send($request) : $this->form($request),
            $rest === 'naptar' => $this->free($request),
            $rest === 'kovetkezo' => $this->part($this->markup->next()),
            $first === self::OWN => $this->own($request, $second),
            $first === Links::DECIDE => $this->decide($request, $second),
            str_ends_with($rest, '.ics') && $second === '' => $this->feed->show(substr($rest, 0, -4)),
            default => $this->booking($request, $first, $second),
        };
    }

    private function form(Request $request): ModulePage|Response
    {
        $html = $this->wizard->draw($request->query->all());

        return $request->has('_part') ? $this->part($html) : $this->page('title', $html);
    }

    private function send(Request $request): ModulePage|Response
    {
        $typed = array_map(fn (mixed $value): string => is_string($value) ? mb_substr($value, 0, 2000) : '', Value::map($request->only(['name', 'email', 'phone', 'note', 'people', 'weeks', 'wanted_day', 'wanted_part', 'gateway'])));
        // Which step this belongs to, and what is still free of it.
        $html = $this->wizard->draw($request->query->all());
        $choice = $this->wizard->choice($request);
        $wait = $request->has('join');
        $fail = fn (array $errors): ModulePage|Response => $this->failed($request, $this->wizard->draw($request->query->all(), Value::texts($errors), $typed));

        if (! SameOrigin::passes($request) || $choice === null || ! str_contains($html, 'b-bk-form')) {
            return $this->failed($request, $html);
        }

        if (! RateLimiter::attempt('booking:'.ClientIp::key($request), self::PER_HOUR, fn (): bool => true, 3600)) {
            return $fail(['form' => (string) __('booking_public.errors.too_many')]);
        }

        $elapsed = $request->input('_elapsed');

        // A robot gets the same thanks as a person; nothing of it is kept.
        if (($request->input('_website') ?? '') !== '' || (is_numeric($elapsed) && (int) $elapsed < self::MIN_MILLISECONDS)) {
            return $this->go($request, $this->urls->to('/'.Links::PATH.'/'.self::OWN.'?kesz=1'));
        }

        $rules = $this->settings->rules();
        $isRequest = $choice->service->kind === 'request';
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            ...($wait ? [] : [
                'phone' => [$rules['phone'] === 'required' ? 'required' : 'nullable', 'string', 'max:60', 'regex:/^[0-9+()\/ .-]*$/'],
                'note' => [$isRequest ? 'required' : 'nullable', 'string', 'max:2000'],
                'people' => ['nullable', 'integer', 'between:1,50'],
                'weeks' => ['nullable', 'integer', 'between:1,'.$choice->service->weeks_max],
                'wanted_day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.now($this->settings->zone())->format('Y-m-d')],
            ]),
        ], [], array_intersect_key(Value::texts(trans('booking_public.fields')), array_flip(['name', 'email', 'phone', 'note', 'people', 'weeks', 'wanted_day'])));

        if ($validator->fails()) {
            return $fail(array_map(fn (array $messages): string => $messages[0], $validator->errors()->messages()));
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $typed['name']));

        if ($wait) {
            $day = $this->words->day($request->query('wait', ''));

            if ($day === null) {
                return $this->failed($request, $html);
            }

            $this->waits->join($choice, $day, $name, $typed['email'], $this->locales->current());

            return $this->go($request, $this->urls->to('/'.Links::PATH.'/'.self::OWN.'?kesz=varolista'));
        }

        $ways = $this->settings->gateways();
        $gateway = in_array($typed['gateway'] ?? '', $ways, true) ? $typed['gateway'] : ($ways[0] ?? null);

        try {
            $booking = $this->bookings->book($choice, ['name' => $name, 'email' => $typed['email'], 'phone' => $rules['phone'] === 'hidden' ? '' : trim($typed['phone'] ?? ''), 'note' => trim($typed['note'] ?? '')], $this->locales->current(), $gateway);
        } catch (BookingException $exception) {
            return $fail(['form' => $exception->text()]);
        }

        $this->leads->record($request, 'booking', $booking->id, $booking->due > 0 ? $booking->due : $booking->price, $booking->currency);

        return $this->go($request, $booking->status === 'unpaid' ? $this->pay($booking) : $this->links->path($booking).'?uj=1');
    }

    /** The page of one booking: "/foglalas/{token}". */
    private function booking(Request $request, string $token, string $what): ModulePage|Response|null
    {
        $booking = $this->links->find($token);

        if ($booking === null) {
            return null;
        }

        $page = $this->links->path($booking);

        if ($what === BookingPayments::BACK) {
            $this->payments->back(BookingPayments::TYPE, $booking->id, $request);

            return redirect($page.'?allapot=1', 303);
        }

        if ($what === 'naptar.ics') {
            $item = $this->words->item($booking, $this->links->of($booking));

            return $item === null ? null : Calendar::response($booking->service_name, $booking->number(), $item);
        }

        $canChange = $this->bookings->isChangeable($booking);
        $canMove = $canChange && $booking->kind === 'time' && $booking->status !== 'unpaid' && $booking->service?->enabled === true;

        if ($what === 'modosit') {
            return $canMove ? $this->move($request, $booking) : redirect($page, 303);
        }

        if ($what !== '') {
            return null;
        }

        if ($request->isMethod('POST')) {
            // Not from another site, and not without end: each one may be a call to the provider or a letter.
            if (! SameOrigin::passes($request) || ! RateLimiter::attempt("booking-page:{$booking->id}", 10, fn (): bool => true, 3600)) {
                return redirect($page, 303);
            }

            if ($request->input('do') === 'cancel') {
                if ($canChange) {
                    $this->bookings->cancel($booking, true);
                }

                return redirect($page, 303);
            }

            return redirect()->away($this->pay($booking), 303);
        }

        $gateway = (string) $booking->gateway;
        $item = $booking->status === 'confirmed' ? $this->words->item($booking, $this->links->of($booking)) : null;
        $all = $this->bookings->together($booking);

        return new ModulePage((string) __('booking_public.page_title'), view('booking.page', [
            'booking' => $booking,
            'details' => $this->words->details($booking),
            'dates' => $all->count() > 1 ? $all->map(fn (Booking $one): array => ['when' => $this->words->when($one), 'off' => $one->status === 'cancelled', 'url' => $one->id === $booking->id ? null : $this->links->path($one)])->all() : [],
            'isNew' => $request->has('uj'),
            'canChange' => $canChange,
            'canMove' => $canMove,
            'cancelHours' => $this->settings->rules()['cancel_hours'],
            'page' => $page,
            'again' => $this->urls->to('/'.Links::PATH),
            'google' => $item === null ? null : Calendar::googleUrl($item),
            'status' => $booking->paid > 0 ? 'paid' : $booking->status,
            'payment' => $this->payments->last(BookingPayments::TYPE, $booking->id),
            'canPay' => $this->payments->canPay(BookingPayments::TYPE, $booking->id),
            'back' => $request->query('allapot'),
            'total' => $this->words->money($booking->due, $booking->currency),
            'method' => $gateway === '' ? '' : (string) __("payments_public.gateways.{$gateway}"),
            'isTest' => $gateway !== '' && $this->gateways->get($gateway)?->isTest() === true,
            'statement' => $gateway === '' ? '' : $this->gateways->statement($gateway, (string) __("payments_public.data.{$gateway}")),
            'payUrl' => $page,
            'measured' => $this->measured($booking, $request->has('uj')),
        ])->render(), private: true);
    }

    /** Another time for it. */
    private function move(Request $request, Booking $booking): ModulePage|Response
    {
        /** @var Service $service */
        $service = $booking->service;
        $page = $this->links->path($booking);
        $staff = $this->settings->rules()['choose_staff'] ? $booking->staff_id : null;
        $error = '';

        if ($request->isMethod('POST') && SameOrigin::passes($request) && ctype_digit($request->string('at')->toString())
            && RateLimiter::attempt("booking-page:{$booking->id}", 10, fn (): bool => true, 3600)) {
            try {
                $this->bookings->move($booking, CarbonImmutable::createFromTimestamp($request->integer('at')), $staff, true);

                return redirect($page, 303);
            } catch (BookingException $exception) {
                $error = $exception->text();
            }
        }

        $query = fn (string $key): ?string => is_string($request->query($key)) ? $request->query($key) : null;
        $day = $this->words->day($query('day') ?? '');
        $link = fn (array $parts): string => $page.'/modosit?'.http_build_query(array_filter(['month' => $query('month'), 'day' => $query('day'), ...$parts], fn (mixed $part): bool => $part !== null));

        return new ModulePage((string) __('booking_public.move_title'), view('booking.move', [
            'error' => $error,
            'now' => $this->words->when($booking),
            'calendar' => $this->month->draw($service, $booking->location_id, $staff, $query('month') ?? substr((string) $query('day'), 0, 7), $link, ['length' => $booking->units, 'picked' => (string) $query('day'), 'without' => $booking->id]),
            'day' => $day,
            'offers' => $day === null ? [] : app(Slots::class)->between($service, $booking->location_id, $staff, $day, 1, $booking->units, $booking->id)[$day->format('Y-m-d')],
            'url' => $page.'/modosit',
            'page' => $page,
        ])->render(), private: true);
    }

    /** From the letter to the site: accept or decline. A letter's link is opened by mail scanners too, so it only asks. */
    private function decide(Request $request, string $token): ModulePage|Response|null
    {
        $booking = $this->links->find($token, 'decide');

        if ($booking === null) {
            return null;
        }

        $error = '';

        if ($request->isMethod('POST') && SameOrigin::passes($request) && $booking->status === 'pending') {
            try {
                $request->input('do') === 'accept' ? $this->bookings->accept($booking) : $this->bookings->cancel($booking, false, mb_substr(trim($request->string('message')->toString()), 0, 1000));

                return redirect($request->getPathInfo(), 303);
            } catch (BookingException $exception) {
                $error = $exception->text();
            }
        }

        return new ModulePage((string) __('booking_public.decide_title'), view('booking.decide', [
            'booking' => $booking, 'error' => $error, 'details' => [...$this->words->details($booking), ...array_filter([(string) __('booking_public.fields.name') => $booking->name, (string) __('booking_public.fields.email') => $booking->email, (string) __('booking_public.fields.phone') => $booking->phone, (string) __('booking_public.fields.note') => (string) $booking->note])],
        ])->render(), private: true);
    }

    /** The bookings of one address, through a link sent to it. */
    private function own(Request $request, string $token): ModulePage|Response
    {
        if ($token !== '') {
            $email = preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1 ? Cache::get('booking-own:'.hash('sha256', $token)) : null;

            if (! is_string($email)) {
                return $this->page('own_title', view('booking.own', ['state' => 'expired'])->render(), true);
            }

            $all = EmailMatch::on(Booking::query()->with(['staff', 'location']), $email)->whereIn('status', Booking::OPEN)->where(fn ($some) => $some->whereNull('ends_at')->orWhere('ends_at', '>', now()))->orderByRaw('starts_at is null')->orderBy('starts_at')->limit(50)->get();

            return $this->page('own_title', view('booking.own', ['state' => 'list', 'bookings' => $all->map(fn (Booking $one): array => ['name' => $one->service_name, 'when' => $this->words->when($one), 'status' => $one->status, 'url' => $this->links->path($one)])->all()])->render(), true);
        }

        if ($request->isMethod('POST')) {
            $email = mb_strtolower(trim($request->string('email', '', true)->toString()));

            if (SameOrigin::passes($request) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
                && RateLimiter::attempt('booking-own:'.ClientIp::key($request), 6, fn (): bool => true, 3600) && RateLimiter::attempt('booking-own-to:'.sha1($email), 3, fn (): bool => true, 3600)
                && EmailMatch::on(Booking::query(), $email)->whereIn('status', Booking::OPEN)->exists()) {
                $secret = Str::random(48);
                Cache::put('booking-own:'.hash('sha256', $secret), $email, now()->addMinutes(self::PORTAL_MINUTES));
                Mail::to($email)->locale($this->locales->current())->queue(new PortalLetter(SiteUrl::to($this->urls->to('/'.Links::PATH.'/'.self::OWN.'/'.$secret))));
            }

            // The same answer either way: nobody finds out who has a booking.
            return redirect($this->urls->to('/'.Links::PATH.'/'.self::OWN.'?kesz=level'), 303);
        }

        return $this->page('own_title', view('booking.own', ['state' => match ($request->query('kesz')) {
            'level' => 'sent', 'varolista' => 'waiting', '1' => 'done', default => 'ask'
        }, 'url' => $this->urls->to('/'.Links::PATH.'/'.self::OWN)])->render());
    }

    /** The month of the public calendar. */
    private function free(Request $request): ?Response
    {
        $service = is_string($request->query('service')) ? Service::query()->where('enabled', true)->find($request->query('service')) : null;

        return $service === null || ! in_array($service->kind, ['time', 'days', 'group', 'queue'], true) ? null : $this->part($this->markup->free($service, is_string($request->query('month')) ? $request->query('month') : null));
    }

    private function pay(Booking $booking): string
    {
        try {
            return $this->payments->start(BookingPayments::TYPE, $booking->id) ?? $this->links->path($booking).'?allapot=1';
        } catch (PaymentException) {
            return $this->links->path($booking).'?allapot=hiba';
        }
    }

    private function failed(Request $request, string $html): ModulePage|Response
    {
        return $request->has('_part') ? $this->part($html, 422) : $this->page('title', $html, status: 422);
    }

    private function go(Request $request, string $url): Response
    {
        return $request->has('_part') ? response()->json(['url' => $url]) : redirect()->away($url, 303);
    }

    private function part(string $html, int $status = 200): Response
    {
        return response($html, $status)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function page(string $title, string $html, bool $isPrivate = false, int $status = 200): ModulePage
    {
        $isForm = $title === 'title';

        return new ModulePage((string) __("booking_public.{$title}"), '<style>'.BookingMarkup::css('booking-form').'</style><div class="b-bk-page"><h1>'.e((string) __("booking_public.{$title}")).'</h1>'.($isForm ? '<div class="b-bk" data-cms-booking>'.$html.'</div>' : $html).'</div>', $status, private: $isPrivate);
    }

    /**
     * For the measuring codes (D-146): nothing of the customer.
     *
     * @return array<string, mixed>|null
     */
    private function measured(Booking $booking, bool $isNew): ?array
    {
        if ($booking->created_at < now()->subHours(48) || in_array($booking->status, ['cancelled', 'unpaid'], true)) {
            return null;
        }

        $value = round((float) Price::decimal($booking->paid), 2);

        return $booking->paid > 0
            ? ['name' => 'purchase', 'id' => $booking->number(), 'value' => $value, 'currency' => $booking->currency, 'tax' => 0, 'shipping' => 0, 'coupon' => null, 'items' => [['id' => (string) $booking->service_id, 'name' => $booking->service_name, 'variant' => '', 'price' => $value, 'quantity' => 1]]]
            // Only right after it: a lead has no number the codes could know it by.
            : ($isNew ? ['name' => 'lead', 'form' => $booking->service_name] : null);
    }
}
