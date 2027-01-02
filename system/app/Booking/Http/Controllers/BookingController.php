<?php

declare(strict_types=1);

namespace App\Booking\Http\Controllers;

use App\Booking\BookingException;
use App\Booking\BookingPayments;
use App\Booking\Bookings;
use App\Booking\Links;
use App\Booking\Models\Booking;
use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Booking\Models\Staff;
use App\Booking\Models\Wait;
use App\Booking\Words;
use App\Content\Locales;
use App\Core\Activity\ActivityLogger;
use App\Core\Leads\LeadSources;
use App\Core\Models\User;
use App\Core\Payments\Payments;
use App\Core\Settings\SiteTime;
use App\Core\System\Csv;
use App\Core\System\Value;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Foglalások. Access is checked by the "can" middleware of the routes. */
final readonly class BookingController
{
    private const array VIEWS = ['upcoming', 'pending', 'past', 'cancelled', 'all'];

    public function __construct(private Bookings $bookings, private Words $words, private Links $links, private SiteTime $time, private ActivityLogger $log) {}

    public function index(Request $request, Payments $payments, LeadSources $leads): Response
    {
        $filters = $this->filters($request);
        $page = $this->query($filters)->with(['staff', 'location'])->paginate(25)->withQueryString();

        return Inertia::render('booking/Index', [
            'bookings' => $page->through(fn (Booking $one): array => [
                'id' => $one->id, 'number' => $one->number(), 'service' => $one->service_name, 'kind' => $one->kind, 'status' => $one->status, 'when' => $this->words->when($one),
                'start' => $one->starts_at === null ? null : $this->time->toInput($one->starts_at), 'staff' => $one->staff?->name, 'staff_id' => $one->staff_id, 'location' => $one->location?->name,
                'name' => $one->name, 'email' => $one->email, 'phone' => $one->phone, 'note' => $one->note, 'admin_note' => $one->admin_note, 'people' => $one->people,
                'price' => $one->price === null ? null : $this->words->money($one->price, $one->currency), 'due' => $one->due > 0 ? $this->words->money($one->due, $one->currency) : null, 'paid' => $one->paid > 0 ? $this->words->money($one->paid, $one->currency) : null,
                'currency' => $one->currency, 'series' => $one->series_id !== null, 'created_at' => $one->created_at->toIso8601ZuluString(), 'url' => $this->links->of($one), 'lead' => $leads->of('booking', $one->id),
                'payments' => $one->due > 0 ? $payments->listed(BookingPayments::TYPE, $one->id) : [],
            ]),
            'filters' => $filters,
            'pending' => Booking::query()->where('status', 'pending')->count(),
            'services' => Service::query()->orderBy('position')->get()->map(fn (Service $one): array => ['id' => $one->id, 'name' => $one->name(), 'kind' => $one->kind, 'units_min' => $one->units_min, 'units_max' => $one->units_max]),
            'staff' => Staff::query()->orderBy('position')->get(['id', 'name']),
            'locations' => Location::query()->orderBy('position')->get(['id', 'name']),
            'waits' => Wait::query()->orderBy('day')->orderBy('created_at')->limit(100)->get()->map(fn (Wait $one): array => ['id' => $one->id, 'name' => $one->name, 'email' => $one->email, 'day' => $one->day->format('Y-m-d'), 'service_id' => $one->service_id, 'told' => $one->told_at !== null]),
        ]);
    }

    /** Written in by the site: somebody rang up. */
    public function store(Request $request, Locales $locales): RedirectResponse
    {
        $input = $request->validate([
            'service' => ['required', Rule::exists('booking_services', 'id')], 'staff' => ['nullable', Rule::exists('booking_staff', 'id')], 'location' => ['nullable', Rule::exists('booking_locations', 'id')],
            'start' => ['required', 'date_format:'.SiteTime::INPUT_FORMAT], 'units' => ['required', 'integer', 'between:1,366'], 'name' => ['required', 'string', 'max:160'], 'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:60'], 'note' => ['nullable', 'string', 'max:2000'], 'tell' => ['required', 'boolean'],
        ], attributes: $this->names());
        $service = Service::query()->whereKey($input['service'])->firstOrFail();

        if (in_array($service->kind, ['group', 'queue', 'request'], true)) {
            throw ValidationException::withMessages(['service' => __('booking.errors.group')]);
        }

        $booking = $this->attempt('start', fn (): Booking => $this->bookings->write($service, Value::text($input['location'] ?? null), Value::text($input['staff'] ?? null), $this->time->fromInput(Value::string($input['start'])), Value::int($input['units']),
            ['name' => Value::string($input['name']), 'email' => Value::string($input['email'] ?? ''), 'phone' => Value::string($input['phone'] ?? ''), 'note' => Value::string($input['note'] ?? '')], $locales->default(), $request->boolean('tell')));

        return $this->done('created', $booking, 'saved', $request);
    }

    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $input = $request->validate([
            'do' => ['required', 'in:accept,cancel,complete,move,note'], 'message' => ['nullable', 'string', 'max:1000'], 'start' => ['required_if:do,move', 'nullable', 'date_format:'.SiteTime::INPUT_FORMAT],
            'staff' => ['nullable', Rule::exists('booking_staff', 'id')], 'admin_note' => ['nullable', 'string', 'max:2000'],
        ], attributes: $this->names());

        if ($input['do'] === 'note') {
            $booking->forceFill(['admin_note' => $input['admin_note'] ?? null])->save();

            return $this->done('updated', $booking, 'saved', $request);
        }

        if (($input['do'] === 'complete' && $booking->status !== 'confirmed') || ($input['do'] === 'cancel' && ! in_array($booking->status, Booking::OPEN, true))) {
            throw ValidationException::withMessages(['do' => __('booking.errors.gone')]);
        }

        $this->attempt($input['do'] === 'move' ? 'start' : 'do', fn () => match ($input['do']) {
            'accept' => $this->bookings->accept($booking),
            'cancel' => $this->bookings->cancel($booking, false, trim(Value::string($input['message'] ?? ''))),
            'complete' => $this->bookings->complete($booking),
            default => $this->bookings->move($booking, $this->time->fromInput(Value::string($input['start'])), Value::text($input['staff'] ?? null), false),
        });

        return $this->done(...match ($input['do']) {
            'accept' => ['accepted', $booking, 'accepted'], 'cancel' => ['cancelled', $booking, 'cancelled'], 'complete' => ['updated', $booking, 'completed'], default => ['moved', $booking, 'moved']
        }, request: $request);
    }

    public function destroy(Request $request, Booking $booking): RedirectResponse
    {
        $this->bookings->delete([$booking->id]);

        return $this->done('deleted', $booking, 'deleted', $request);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($this->filters($request))->with(['staff', 'location']);
        $columns = ['number', 'service', 'when', 'staff', 'place', 'name', 'email', 'phone', 'people', 'price', 'paid', 'note'];

        return response()->streamDownload(function () use ($query, $columns): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{feff}");
            fputcsv($out, array_map(fn (string $key): string => (string) __("booking_public.fields.{$key}"), $columns), ';', '"', '');

            foreach ($query->limit(10000)->cursor() as $one) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $one->number(), $one->service_name, $this->words->when($one), $one->staff->name ?? '', $one->location->name ?? '', $one->name, $one->email, $one->phone, (string) $one->people,
                    $one->price === null ? '' : $this->words->money($one->price, $one->currency), $one->paid > 0 ? $this->words->money($one->paid, $one->currency) : '', (string) $one->note,
                ]), ';', '"', '');
            }

            fclose($out);
        }, 'foglalasok.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{view: string, q: string, service: string, staff: string} */
    private function filters(Request $request): array
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? mb_substr(trim($request->query($key)), 0, 100) : '';

        return ['view' => in_array($text('view'), self::VIEWS, true) ? $text('view') : 'upcoming', 'q' => $text('q'), 'service' => $text('service'), 'staff' => $text('staff')];
    }

    /**
     * @param  array{view: string, q: string, service: string, staff: string}  $filters
     * @return Builder<Booking>
     */
    private function query(array $filters): Builder
    {
        $bookings = Booking::query()
            ->when($filters['service'] !== '', fn ($some) => $some->where('service_id', $filters['service']))
            ->when($filters['staff'] !== '', fn ($some) => $some->where('staff_id', $filters['staff']))
            ->when($filters['q'] !== '', function ($some) use ($filters): void {
                $like = '%'.addcslashes($filters['q'], '%_\\').'%';
                $some->where(fn ($any) => $any->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('id', 'like', '%'.strtolower(addcslashes(preg_replace('/^b-/i', '', $filters['q']) ?? '', '%_\\'))));
            });

        return match ($filters['view']) {
            'upcoming' => $bookings->whereIn('status', ['confirmed', 'unpaid'])->where(fn ($some) => $some->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->orderByRaw('starts_at is null')->orderBy('starts_at')->orderBy('id'),
            'pending' => $bookings->where('status', 'pending')->orderBy('created_at')->orderBy('id'),
            'past' => $bookings->whereIn('status', ['confirmed', 'completed'])->where('ends_at', '<', now())->orderByDesc('starts_at')->orderByDesc('id'),
            'cancelled' => $bookings->where('status', 'cancelled')->orderByDesc('updated_at')->orderByDesc('id'),
            default => $bookings->orderByDesc('id'),
        };
    }

    /**
     * @template T
     *
     * @param  callable(): T  $run
     * @return T
     */
    private function attempt(string $field, callable $run): mixed
    {
        try {
            return $run();
        } catch (BookingException $exception) {
            throw ValidationException::withMessages([$field => __('booking.errors.'.(in_array($exception->reason, ['gone', 'busy'], true) ? $exception->reason : 'taken'))]);
        }
    }

    private function done(string $action, Booking $booking, string $message, Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        // Its number only: nothing of the customer goes into the log.
        $this->log->log("booking.{$action}", $action === 'deleted' ? null : $booking, ['name' => $booking->number()], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __("booking.{$message}")]);

        return back();
    }

    /** @return array<string, string> */
    private function names(): array
    {
        return Value::texts(trans('booking.fields'));
    }
}
