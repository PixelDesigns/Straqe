<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\EmbedSource;
use Illuminate\Http\Request;

/** The bookings on a page: the form, the free days, the opening hours, what comes next. */
final readonly class BookingEmbed implements EmbedSource
{
    public const string FORM = 'booking-form';

    public const string FREE = 'booking-calendar';

    public const string HOURS = 'booking-hours';

    public const string NEXT = 'booking-next';

    public const array KINDS = [self::FORM, self::FREE, self::HOURS, self::NEXT];

    private const string ALL = 'all';

    public function __construct(private string $kind, private Wizard $wizard, private BookingMarkup $markup) {}

    public function options(): array
    {
        return match ($this->kind) {
            self::HOURS => [['id' => self::ALL, 'name' => (string) __('booking.general_hours')], ...array_values(Location::query()->where('enabled', true)->orderBy('position')->get()->map(fn (Location $one): array => ['id' => $one->id, 'name' => $one->name])->all())],
            self::NEXT => [['id' => self::ALL, 'name' => (string) __('booking.all')]],
            default => [
                ...($this->kind === self::FORM ? [['id' => self::ALL, 'name' => (string) __('booking.all_services')]] : []),
                ...array_values(Service::query()->where('enabled', true)->when($this->kind === self::FREE, fn ($services) => $services->where('kind', '!=', 'request'))->orderBy('position')->get()->map(fn (Service $one): array => ['id' => $one->id, 'name' => $one->name()])->all()),
            ],
        };
    }

    public function render(string $id): string
    {
        if ($this->kind === self::HOURS) {
            $location = $id === self::ALL ? null : Location::query()->where('enabled', true)->find($id);

            return $id !== self::ALL && $location === null ? '' : $this->markup->hours($location);
        }

        if ($this->kind === self::NEXT) {
            return $this->markup->later('kovetkezo', '', (string) __('booking_public.open'));
        }

        if ($this->kind === self::FORM && $id === self::ALL) {
            return $this->wizard->start(null);
        }

        $service = Service::query()->where('enabled', true)->find($id);

        return match (true) {
            $service === null => '',
            $this->kind === self::FORM => $this->wizard->start($service->id),
            default => $this->markup->later('naptar?service='.$service->id, '?service='.$service->id, (string) __('booking_public.open')),
        };
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, '', status: 404);
    }
}
