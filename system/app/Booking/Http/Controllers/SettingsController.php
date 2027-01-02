<?php

declare(strict_types=1);

namespace App\Booking\Http\Controllers;

use App\Booking\BookingFeed;
use App\Booking\BookingSettings;
use App\Booking\Hours;
use App\Booking\Links;
use App\Booking\Mail\CustomerLetter;
use App\Booking\Models\Booking;
use App\Booking\Models\DayOff;
use App\Booking\Models\Location;
use App\Booking\Models\Staff;
use App\Content\Events\PublicContentChanged;
use App\Content\Locales;
use App\Content\PublicUrls;
use App\Core\Activity\ActivityLogger;
use App\Core\Http\SiteUrl;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Foglalások → Beállítások: opening hours, people, places, days off, letters, rules. Each part is saved by itself, as a whole. */
final readonly class SettingsController
{
    public const array PARTS = ['hours', 'staff', 'locations', 'days-off', 'letters', 'rules'];

    public function __construct(private BookingSettings $booking, private Settings $settings) {}

    public function show(BookingFeed $feed, Locales $locales, Gateways $gateways, PublicUrls $urls): Response
    {
        $rules = $this->booking->rules();

        return Inertia::render('booking/Settings', [
            'hours' => (object) $this->booking->hours(),
            'staff' => Staff::query()->orderBy('position')->get()->map(fn (Staff $one): array => [...$one->only(['id', 'name', 'role', 'email', 'locations', 'enabled']), 'hours' => $one->hours === null ? null : (object) Hours::clean($one->hours)]),
            'locations' => Location::query()->orderBy('position')->get()->map(fn (Location $one): array => [...$one->only(['id', 'name', 'address', 'enabled']), 'hours' => $one->hours === null ? null : (object) Hours::clean($one->hours)]),
            'daysOff' => DayOff::query()->where('last', '>=', now()->subDay()->format('Y-m-d'))->orderBy('first')->get()->map(fn (DayOff $one): array => ['id' => $one->id, 'staff_id' => $one->staff_id, 'location_id' => $one->location_id, 'first' => $one->first->format('Y-m-d'), 'last' => $one->last->format('Y-m-d'), 'name' => $one->name]),
            'letters' => array_map(fn (string $kind): array => [
                'kind' => $kind, 'enabled' => $this->booking->letter($kind, $locales->default())['enabled'],
                'texts' => array_map(fn (string $locale): array => ['locale' => $locale, 'subject' => $this->booking->letter($kind, $locale)['subject'], 'body' => $this->booking->letter($kind, $locale)['body'], 'default_subject' => __("booking_public.mail.{$kind}.subject", [], $locale), 'default_body' => __("booking_public.mail.{$kind}.body", [], $locale)], $locales->all()),
            ], BookingSettings::LETTERS),
            'tags' => array_map(fn (string $tag): string => '{'.$tag.'}', CustomerLetter::TAGS),
            'rules' => $rules,
            'fallbackNotify' => $this->settings->string('mail.from_address'),
            'currencies' => array_keys(Price::CURRENCIES),
            'gateways' => array_map(fn (string $key): array => ['key' => $key, 'ready' => in_array($key, $gateways->ready($rules['currency']), true)], array_keys(Gateways::ALL)),
            'languages' => $locales->options(),
            'feed' => $feed->url(),
            'address' => SiteUrl::to($urls->to('/'.Links::PATH)),
        ]);
    }

    public function update(Request $request, string $part, Locales $locales, ActivityLogger $log): RedirectResponse
    {
        match ($part) {
            'hours' => $this->saveHours($request),
            'staff' => $this->saveStaff($request),
            'locations' => $this->saveLocations($request),
            'days-off' => $this->saveDaysOff($request),
            'letters' => $this->saveLetters($request, $locales),
            default => $this->saveRules($request),
        };
        $log->log('settings.updated', meta: ['section' => 'booking']);
        event(new PublicContentChanged);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    public function feed(Request $request, BookingFeed $feed, ActivityLogger $log): RedirectResponse
    {
        $feed->renew($request->boolean('on'));
        $log->log('settings.updated', meta: ['section' => 'booking']);

        return back();
    }

    private function saveHours(Request $request): void
    {
        $hours = Hours::clean($request->input('hours'));

        if ($hours === []) {
            throw ValidationException::withMessages(['hours' => __('booking.errors.hours')]);
        }

        $this->settings->set(['booking.hours' => $hours]);
    }

    private function saveStaff(Request $request): void
    {
        $input = $this->input($request, ['list.*.role' => ['nullable', 'string', 'max:160'], 'list.*.email' => ['nullable', 'email', 'max:190'], 'list.*.locations' => ['nullable', 'array'], 'list.*.locations.*' => [Rule::exists('booking_locations', 'id')]]);
        $this->sync(Staff::class, $input, 'staff_id', fn (array $row): array => ['role' => $row['role'] ?? '', 'email' => mb_strtolower(Value::string($row['email'] ?? '')), 'locations' => ($row['locations'] ?? null) ?: null]);
    }

    private function saveLocations(Request $request): void
    {
        $this->sync(Location::class, $this->input($request, ['list.*.address' => ['nullable', 'string', 'max:300']]), 'location_id', fn (array $row): array => ['address' => $row['address'] ?? '']);
    }

    private function saveDaysOff(Request $request): void
    {
        $list = $request->validate([
            'list' => ['present', 'list', 'max:300'], 'list.*.first' => ['required', 'date_format:Y-m-d'], 'list.*.last' => ['required', 'date_format:Y-m-d', 'after_or_equal:list.*.first'], 'list.*.name' => ['nullable', 'string', 'max:160'],
            'list.*.staff_id' => ['nullable', Rule::exists('booking_staff', 'id')], 'list.*.location_id' => ['nullable', Rule::exists('booking_locations', 'id')],
        ], attributes: ['list.*.first' => __('booking.fields.first'), 'list.*.last' => __('booking.fields.last')])['list'];
        DB::transaction(function () use ($list): void {
            DayOff::query()->delete();

            foreach (Value::rows($list) as $row) {
                (new DayOff)->forceFill(['first' => $row['first'], 'last' => $row['last'], 'name' => $row['name'] ?? '', 'staff_id' => $row['staff_id'] ?? null, 'location_id' => $row['location_id'] ?? null])->save();
            }
        });
    }

    private function saveLetters(Request $request, Locales $locales): void
    {
        $list = $request->validate([
            'letters' => ['required', 'list', 'max:10'], 'letters.*.kind' => ['required', Rule::in(BookingSettings::LETTERS)], 'letters.*.enabled' => ['required', 'boolean'], 'letters.*.texts' => ['required', 'list'],
            'letters.*.texts.*.locale' => ['required', Rule::in($locales->all())], 'letters.*.texts.*.subject' => ['nullable', 'string', 'max:200'], 'letters.*.texts.*.body' => ['nullable', 'string', 'max:5000'],
        ])['letters'];
        $letters = [];

        foreach (Value::rows($list) as $letter) {
            $of = fn (string $key): array => array_filter(array_map(trim(...), Value::texts(array_column(Value::rows($letter['texts']), $key, 'locale'))), fn (string $text): bool => $text !== '');
            $letters[Value::string($letter['kind'])] = ['enabled' => (bool) $letter['enabled'], 'subject' => $of('subject'), 'body' => $of('body')];
        }

        $this->settings->set(['booking.letters' => $letters]);
    }

    private function saveRules(Request $request): void
    {
        $input = $request->validate([
            'currency' => ['required', Rule::in(array_keys(Price::CURRENCIES))], 'notify' => ['nullable', 'email', 'max:190'], 'cancel_hours' => ['required', 'integer', 'between:0,720'], 'reminder_hours' => ['required', 'integer', 'between:0,336'],
            'choose_staff' => ['required', 'boolean'], 'phone' => ['required', 'in:hidden,optional,required'], 'wait' => ['required', 'boolean'], 'pay_minutes' => ['required', 'integer', 'between:15,1440'],
            'gateways' => ['present', 'list'], 'gateways.*' => [Rule::in(array_keys(Gateways::ALL))],
        ], attributes: Value::texts(trans('booking.fields')));
        $this->settings->set(['booking.rules' => [
            ...$input, 'notify' => Value::string($input['notify'] ?? ''), 'cancel_hours' => Value::int($input['cancel_hours']), 'reminder_hours' => Value::int($input['reminder_hours']), 'pay_minutes' => Value::int($input['pay_minutes']),
            'choose_staff' => $request->boolean('choose_staff'), 'wait' => $request->boolean('wait'),
        ]]);
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @return list<array<string, mixed>>
     */
    private function input(Request $request, array $rules): array
    {
        return Value::rows($request->validate([
            'list' => ['present', 'list', 'max:200'], 'list.*.id' => ['nullable', 'string'], 'list.*.name' => ['required', 'string', 'max:160'], 'list.*.enabled' => ['required', 'boolean'], 'list.*.hours' => ['nullable', 'array'], ...$rules,
        ], attributes: ['list.*.name' => __('booking.fields.name'), 'list.*.email' => __('booking.fields.email')])['list']);
    }

    /**
     * The whole list: what is missing from it goes, unless it has bookings to come.
     *
     * @param  class-string<Staff>|class-string<Location>  $model
     * @param  list<array<string, mixed>>  $list
     * @param  Closure(array<string, mixed>): array<string, mixed>  $more
     */
    private function sync(string $model, array $list, string $key, Closure $more): void
    {
        DB::transaction(function () use ($model, $list, $key, $more): void {
            $gone = $model::query()->whereKeyNot(array_values(array_filter(array_column($list, 'id'))))->get();

            foreach ($gone as $one) {
                if (Booking::query()->where($key, $one->id)->whereIn('status', Booking::OPEN)->where('ends_at', '>', now())->exists()) {
                    throw ValidationException::withMessages(['list' => __('booking.errors.in_use', ['name' => $one->name])]);
                }

                $one->delete();
            }

            foreach ($list as $position => $row) {
                /** @var Model $one */
                $one = $model::query()->find($row['id'] ?? '') ?? new $model;
                $one->forceFill(['name' => $row['name'], 'enabled' => (bool) $row['enabled'], 'position' => $position, 'hours' => is_array($row['hours'] ?? null) ? Hours::clean($row['hours']) : null, ...$more($row)])->save();
            }
        });
    }
}
