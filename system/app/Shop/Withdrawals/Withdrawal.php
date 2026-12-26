<?php

declare(strict_types=1);

namespace App\Shop\Withdrawals;

use App\Shop\Orders\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's statement of withdrawal, as it was sent.
 *
 * @property string $id
 * @property string|null $order_id
 * @property string $order_number as it was typed
 * @property string $name
 * @property string $email
 * @property string|null $what which items, when not all
 * @property string $status one of STATUSES
 * @property string|null $staff_note
 * @property string $locale
 * @property CarbonImmutable $created_at
 * @property-read Order|null $order
 */
class Withdrawal extends Model
{
    use HasUlids;

    public const array STATUSES = ['new', 'accepted', 'refunded', 'rejected'];

    protected $table = 'shop_withdrawals';

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
