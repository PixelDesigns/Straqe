<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Core\Money\Price;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Change it through OrderService.
 *
 * @property string $id
 * @property string $number
 * @property string|null $customer_id the account it was ordered from, or that has the address (M15.8)
 * @property string $token of the customer's secret link
 * @property string $status one of STATUSES
 * @property string $payment_status one of PAYMENT_STATUSES
 * @property string $locale
 * @property string $currency
 * @property string $email
 * @property string $name
 * @property string|null $phone
 * @property array{name: string, company?: string|null, tax_number?: string|null, country?: string, zip: string, city: string, address: string} $billing
 * @property array{name: string, country?: string, zip: string, city: string, address: string}|null $shipping null when fetched, or nothing to ship
 * @property array{carrier: string, id: string, name: string, zip: string, city: string, address: string, country: string}|null $point the pickup point it goes to
 * @property string|null $note
 * @property string|null $staff_note
 * @property string|null $tracking
 * @property string|null $shipping_key
 * @property string|null $shipping_name
 * @property string $payment_key
 * @property string $payment_name
 * @property string|null $coupon_id
 * @property string|null $coupon_code
 * @property int $total_net
 * @property int $total_gross
 * @property array{mode: string, country: string, vat_number?: string, name?: string, checked_at?: int}|null $tax why this VAT was charged
 * @property bool $holds_stock
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $waiver_at the customer asked for the download at once, losing the right to withdraw from it
 * @property CarbonImmutable|null $anonymized_at only what the invoice needs is left (OrderData)
 */
class Order extends Model
{
    use HasUlids;

    public const array STATUSES = ['new', 'processing', 'shipped', 'completed', 'cancelled'];

    public const array PAYMENT_STATUSES = ['pending', 'paid', 'refunded'];

    protected $table = 'shop_orders';

    /** @var list<string> */
    protected $hidden = ['token'];

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('id');
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderByDesc('id');
    }

    public function price(int $amount, ?string $locale = null): string
    {
        return Price::format($amount, $this->currency, $locale ?? $this->locale);
    }

    /**
     * Paid, or sent to be paid at the door: an order somebody only placed is not a purchase.
     *
     * @param  Builder<Order>  $orders
     */
    #[Scope]
    protected function bought(Builder $orders): void
    {
        $orders->where('status', '!=', 'cancelled')->where(fn (Builder $some) => $some->where('payment_status', 'paid')->orWhere(fn (Builder $sent) => $sent->where('payment_status', 'pending')->whereIn('status', ['shipped', 'completed'])));
    }

    public function isBought(): bool
    {
        return $this->status !== 'cancelled' && ($this->payment_status === 'paid' || ($this->payment_status === 'pending' && in_array($this->status, ['shipped', 'completed'], true)));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['billing' => 'array', 'shipping' => 'array', 'point' => 'array', 'tax' => 'array', 'anonymized_at' => 'datetime', 'waiver_at' => 'datetime', 'total_net' => 'integer', 'total_gross' => 'integer', 'holds_stock' => 'boolean'];
    }
}
