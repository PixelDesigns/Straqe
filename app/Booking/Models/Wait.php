<?php

declare(strict_types=1);

namespace App\Booking\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Somebody who would come on a full day, if a time gets free.
 *
 * @property string $id
 * @property string $service_id
 * @property string|null $staff_id
 * @property string|null $location_id
 * @property CarbonImmutable $day
 * @property string $name
 * @property string $email
 * @property string $locale
 * @property CarbonImmutable|null $told_at
 * @property CarbonImmutable $created_at
 */
class Wait extends Model
{
    use HasUlids;

    protected $table = 'booking_waits';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'told_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
