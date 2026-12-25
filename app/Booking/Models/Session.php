<?php

declare(strict_types=1);

namespace App\Booking\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * One date of a group: a class, a tour.
 *
 * @property string $id
 * @property string $service_id
 * @property string|null $staff_id
 * @property string|null $location_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property int $capacity
 * @property bool $cancelled
 */
class Session extends Model
{
    use HasUlids;

    protected $table = 'booking_sessions';

    /** Places nobody has yet; with a booking to leave out, as others have just written it. */
    public function left(?string $without = null): int
    {
        return max(0, $this->capacity - (int) Booking::query()->taking()->where('session_id', $this->id)->when($without !== null, fn ($bookings) => $bookings->whereKeyNot($without)->lockForUpdate())->sum('people'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'capacity' => 'integer', 'cancelled' => 'boolean'];
    }
}
