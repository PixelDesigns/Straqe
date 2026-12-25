<?php

declare(strict_types=1);

namespace App\Booking\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Days nothing can be booked on: of everybody, of a place or of one of the staff.
 *
 * @property string $id
 * @property string|null $staff_id
 * @property string|null $location_id
 * @property CarbonImmutable $first
 * @property CarbonImmutable $last
 * @property string $name what the visitors read: "Vacation"
 */
class DayOff extends Model
{
    use HasUlids;

    protected $table = 'booking_days_off';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['first' => 'immutable_date', 'last' => 'immutable_date'];
    }
}
