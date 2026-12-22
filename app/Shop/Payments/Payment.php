<?php

declare(strict_types=1);

namespace App\Shop\Payments;

use App\Shop\Orders\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One try to pay an order online. Change it through Payments.
 *
 * @property string $id
 * @property string $order_id
 * @property string $gateway
 * @property string $ref ours, the provider gets and gives it back
 * @property string|null $provider_id
 * @property string|null $transaction_id what the customer can refer to
 * @property string|null $url where the customer pays
 * @property bool $is_test
 * @property string $status one of the constants
 * @property int $amount
 * @property string $currency
 * @property int $refunded
 * @property string|null $error
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $checked_at when the provider was last asked
 * @property CarbonImmutable $created_at
 * @property-read Order $order
 */
class Payment extends Model
{
    use HasUlids;

    /** Sent to pay; nothing happened yet. */
    public const string STARTED = 'started';

    /** The customer did their part, the provider has not finished. */
    public const string PROCESSING = 'processing';

    /** The bank said yes; the provider has not closed it yet. */
    public const string AUTHORIZED = 'authorized';

    public const string PAID = 'paid';

    /** Something may still happen to them. */
    public const array OPEN = [self::STARTED, self::PROCESSING, self::AUTHORIZED];

    /** The bank said no. */
    public const string FAILED = 'failed';

    public const string CANCELLED = 'cancelled';

    /** Not paid in time. */
    public const string EXPIRED = 'expired';

    protected $table = 'shop_payments';

    /** @var list<string> */
    protected $hidden = ['url'];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** What can still be given back. */
    public function remaining(): int
    {
        return $this->status === self::PAID ? max(0, $this->amount - $this->refunded) : 0;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'amount' => 'integer', 'refunded' => 'integer', 'expires_at' => 'datetime', 'checked_at' => 'datetime'];
    }
}
