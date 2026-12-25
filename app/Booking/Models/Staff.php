<?php

declare(strict_types=1);

namespace App\Booking\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Who or what is booked: a person, a room, a machine. One booking at a time.
 *
 * @property string $id
 * @property string $name
 * @property string $role
 * @property string $email told about their own bookings
 * @property array<string, list<array{string, string}>>|null $hours null: those of the place
 * @property list<string>|null $locations null: everywhere
 * @property bool $enabled
 * @property int $position
 */
class Staff extends Model
{
    use HasUlids;

    protected $table = 'booking_staff';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hours' => 'array', 'locations' => 'array', 'enabled' => 'boolean', 'position' => 'integer'];
    }
}
