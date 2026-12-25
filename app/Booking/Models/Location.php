<?php

declare(strict_types=1);

namespace App\Booking\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string $address
 * @property array<string, list<array{string, string}>>|null $hours null: the opening hours of the site
 * @property bool $enabled
 * @property int $position
 */
class Location extends Model
{
    use HasUlids;

    protected $table = 'booking_locations';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hours' => 'array', 'enabled' => 'boolean', 'position' => 'integer'];
    }
}
