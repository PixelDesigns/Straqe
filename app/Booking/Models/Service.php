<?php

declare(strict_types=1);

namespace App\Booking\Models;

use App\Content\Locales;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * What can be booked.
 *
 * @property string $id
 * @property array<string, string> $names by language
 * @property array<string, string>|null $texts by language
 * @property string $kind one of KINDS
 * @property int $minutes how long it is; with a length to choose, how long one unit is
 * @property int $units_min
 * @property int $units_max more than units_min: the customer chooses the length (days for "days")
 * @property int|null $step a start in every so many minutes; null: back to back, in fixed bands
 * @property int $buffer_before in minutes
 * @property int $buffer_after
 * @property int|null $price for a unit and a person, in ten-thousandths
 * @property string $payment one of PAYMENTS
 * @property int|null $deposit a percentage, or an amount in ten-thousandths
 * @property int $notice_hours
 * @property int $horizon_days
 * @property bool $approval somebody has to accept it
 * @property bool $holds the time is taken while it waits for that
 * @property int $capacity places of a session, numbers of a day in the queue
 * @property int $weeks_max the same time in so many weeks, in one go
 * @property array<string, list<array{string, string}>>|null $hours only then, inside the opening hours
 * @property list<string>|null $staff null: anybody
 * @property list<string>|null $locations null: everywhere
 * @property string $color
 * @property bool $enabled
 * @property int $position
 */
class Service extends Model
{
    use HasUlids;

    /** A time; whole days; a session of a group; a number in the queue of a day; only asking for a price. */
    public const array KINDS = ['time', 'days', 'group', 'queue', 'request'];

    public const array PAYMENTS = ['none', 'full', 'percent', 'fixed'];

    protected $table = 'booking_services';

    /** @var array<string, mixed> */
    protected $attributes = [
        'kind' => 'time', 'minutes' => 60, 'units_min' => 1, 'units_max' => 1, 'buffer_before' => 0, 'buffer_after' => 0, 'payment' => 'none', 'notice_hours' => 2, 'horizon_days' => 60,
        'approval' => false, 'holds' => true, 'capacity' => 1, 'weeks_max' => 1, 'color' => '', 'enabled' => true, 'position' => 0,
    ];

    public function name(?string $locale = null): string
    {
        return $this->text($this->names, $locale);
    }

    public function description(?string $locale = null): string
    {
        return $this->text($this->texts ?? [], $locale);
    }

    public function hasLength(): bool
    {
        return $this->kind === 'days' || ($this->kind === 'time' && $this->units_max > $this->units_min);
    }

    /** What it costs altogether. */
    public function total(int $units, int $people, int $weeks): ?int
    {
        return $this->price === null ? null : $this->price * $units * $people * $weeks;
    }

    /** @param array<string, string> $texts */
    private function text(array $texts, ?string $locale): string
    {
        $locales = app(Locales::class);

        return ($texts[$locale ?? $locales->current()] ?? '') ?: ($texts[$locales->default()] ?? '') ?: (string) (array_values(array_filter($texts))[0] ?? '');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'names' => 'array', 'texts' => 'array', 'hours' => 'array', 'staff' => 'array', 'locations' => 'array', 'approval' => 'boolean', 'holds' => 'boolean', 'enabled' => 'boolean',
            'minutes' => 'integer', 'units_min' => 'integer', 'units_max' => 'integer', 'step' => 'integer', 'buffer_before' => 'integer', 'buffer_after' => 'integer', 'price' => 'integer', 'deposit' => 'integer',
            'notice_hours' => 'integer', 'horizon_days' => 'integer', 'capacity' => 'integer', 'weeks_max' => 'integer', 'position' => 'integer',
        ];
    }
}
