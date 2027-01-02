<?php

declare(strict_types=1);

namespace App\Booking\Http\Controllers;

use App\Booking\Bookings;
use App\Booking\BookingSettings;
use App\Booking\Hours;
use App\Booking\Http\Requests\ServiceRequest;
use App\Booking\Models\Booking;
use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Booking\Models\Session;
use App\Booking\Models\Staff;
use App\Booking\Words;
use App\Content\Events\PublicContentChanged;
use App\Content\Locales;
use App\Core\Activity\ActivityLogger;
use App\Core\Calendar\Moments;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Foglalások → Szolgáltatások, with the dates of the groups. */
final readonly class ServiceController
{
    public function __construct(private BookingSettings $settings, private ActivityLogger $log) {}

    public function index(Words $words, Locales $locales): Response
    {
        $zone = $this->settings->zone();
        $staff = Staff::query()->orderBy('position')->get(['id', 'name']);
        $sessions = Session::query()->where('ends_at', '>', now())->orderBy('starts_at')->limit(300)->get();

        return Inertia::render('booking/Services', [
            'services' => Service::query()->orderBy('position')->orderBy('id')->get()->map(fn (Service $one): array => [
                ...$one->only(['id', 'kind', 'minutes', 'units_min', 'units_max', 'step', 'buffer_before', 'buffer_after', 'payment', 'notice_hours', 'horizon_days', 'approval', 'holds', 'capacity', 'weeks_max', 'staff', 'locations', 'color', 'enabled']),
                'names' => (object) $one->names, 'texts' => (object) ($one->texts ?? []), 'title' => $one->name(), 'price' => $one->price === null ? null : Price::decimal($one->price), 'price_text' => $words->price($one), 'length_text' => $one->kind === 'time' || $one->kind === 'group' ? Words::length($one->minutes) : '',
                'deposit' => $one->deposit === null ? null : ($one->payment === 'fixed' ? Price::decimal($one->deposit) : (string) $one->deposit), 'hours' => $one->hours === null ? null : (object) Hours::clean($one->hours),
                'sessions' => array_values($sessions->where('service_id', $one->id)->map(fn (Session $session): array => [
                    'id' => $session->id, 'when' => Moments::range($session->starts_at->setTimezone($zone), $session->ends_at->setTimezone($zone), false), 'staff' => $staff->firstWhere('id', $session->staff_id)?->name,
                    'capacity' => $session->capacity, 'taken' => $session->capacity - $session->left(), 'cancelled' => $session->cancelled,
                ])->all()),
            ]),
            'staff' => $staff,
            'locations' => Location::query()->orderBy('position')->get(['id', 'name']),
            'languages' => $locales->options(),
            'currency' => $this->settings->currency(),
            'canPay' => $this->settings->gateways() !== [],
        ]);
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        $service = new Service;
        $service->forceFill([...$request->service(), 'position' => Value::int(Service::query()->max('position')) + 1])->save();

        return $this->done('service_created', $service, $request);
    }

    public function update(ServiceRequest $request, Service $service): RedirectResponse
    {
        $service->forceFill($request->service())->save();

        return $this->done('service_updated', $service, $request);
    }

    /** The bookings stay, under the name the service had. */
    public function destroy(Request $request, Service $service): RedirectResponse
    {
        $service->delete();

        return $this->done('service_deleted', $service, $request, 'deleted');
    }

    public function order(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'list', 'max:500'], 'ids.*' => ['string']])['ids'];

        foreach (Value::strings($ids) as $position => $id) {
            Service::query()->whereKey($id)->update(['position' => $position]);
        }

        event(new PublicContentChanged);

        return back();
    }

    /** Dates of a group, also every week. */
    public function addSessions(Request $request, Service $service, SiteTime $time): RedirectResponse
    {
        abort_unless($service->kind === 'group', 404);
        $input = $request->validate([
            'start' => ['required', 'date_format:'.SiteTime::INPUT_FORMAT, 'after:now'], 'weeks' => ['required', 'integer', 'between:1,52'], 'capacity' => ['required', 'integer', 'between:1,1000'],
            'staff' => ['nullable', Rule::exists('booking_staff', 'id')], 'location' => ['nullable', Rule::exists('booking_locations', 'id')],
        ], attributes: Value::texts(trans('booking.fields')));
        $first = $time->fromInput(Value::string($input['start']))->setTimezone($this->settings->zone());

        for ($week = 0; $week < Value::int($input['weeks']); $week++) {
            $start = $first->addWeeks($week);
            (new Session)->forceFill(['service_id' => $service->id, 'staff_id' => $input['staff'] ?? null, 'location_id' => $input['location'] ?? null, 'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes($service->minutes)->utc(), 'capacity' => Value::int($input['capacity'])])->save();
        }

        return $this->done('service_updated', $service, $request);
    }

    /** Who had a place gets a letter; a date nobody booked goes without a trace. */
    public function cancelSession(Request $request, Session $session, Bookings $bookings): RedirectResponse
    {
        $message = Value::string($request->validate(['message' => ['nullable', 'string', 'max:1000']])['message'] ?? '');
        $all = Booking::query()->where('session_id', $session->id)->whereIn('status', Booking::OPEN)->get();
        $session->forceFill(['cancelled' => true])->save();
        $all->each(fn (Booking $one) => $bookings->cancel($one, false, trim($message)));

        if ($all->isEmpty()) {
            $session->delete();
        }

        return $this->done('service_updated', Service::query()->findOrFail($session->service_id), $request);
    }

    private function done(string $action, Service $service, Request $request, string $message = 'saved'): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->log->log("booking.{$action}", null, ['name' => $service->name()], $user);
        event(new PublicContentChanged);
        Inertia::flash('toast', ['type' => 'success', 'message' => __("booking.{$message}")]);

        return back();
    }
}
