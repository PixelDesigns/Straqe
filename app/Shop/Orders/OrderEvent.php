<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What happened to an order.
 *
 * @property int $id
 * @property string $order_id
 * @property int|null $user_id null for the customer or the system
 * @property string $type placed, status, payment, tracking, mail, refund, payment_problem or withdrawal
 * @property string $value
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
class OrderEvent extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'shop_order_events';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
