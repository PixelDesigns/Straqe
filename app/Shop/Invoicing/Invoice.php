<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Shop\Orders\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An invoice of an order, or its reversal. The document itself is at the
 * provider. Change it through Invoices.
 *
 * @property string $id
 * @property string $order_id
 * @property string $provider one of Invoicers::ALL
 * @property string $kind INVOICE or STORNO
 * @property string $ref
 * @property string|null $number
 * @property string|null $provider_id
 * @property string $status one of the constants
 * @property string|null $error
 * @property string|null $cancels_id the invoice a reversal is of
 * @property CarbonImmutable|null $paid_at when the provider was told that it is paid
 * @property CarbonImmutable $created_at
 * @property-read Order $order
 */
class Invoice extends Model
{
    use HasUlids;

    public const string INVOICE = 'invoice';

    public const string STORNO = 'storno';

    /** Sent, but no answer came: it may be there. */
    public const string PENDING = 'pending';

    public const string ISSUED = 'issued';

    /** The provider said no; nothing was made. */
    public const string FAILED = 'failed';

    /** Reversed by a storno invoice. */
    public const string CANCELLED = 'cancelled';

    protected $table = 'shop_invoices';

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['paid_at' => 'immutable_datetime'];
    }

    /** Has a number, so it can be downloaded. */
    public function isMade(): bool
    {
        return in_array($this->status, [self::ISSUED, self::CANCELLED], true);
    }
}
