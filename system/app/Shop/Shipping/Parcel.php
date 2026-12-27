<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A parcel of an order, registered at its carrier. Change it through Parcels.
 *
 * @property string $id
 * @property string $order_id
 * @property string $carrier one of Couriers::ALL
 * @property string $number
 * @property string|null $reference
 * @property string $format of the label: pdf or gif
 * @property int $cod
 * @property int $weight in grams
 * @property bool $is_test made in the test system of the carrier: nobody comes for it
 * @property CarbonImmutable $created_at
 */
class Parcel extends Model
{
    use HasUlids;

    protected $table = 'shop_parcels';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cod' => 'integer', 'weight' => 'integer', 'is_test' => 'boolean'];
    }
}
