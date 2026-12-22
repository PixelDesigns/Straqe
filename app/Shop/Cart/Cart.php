<?php

declare(strict_types=1);

namespace App\Shop\Cart;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $token_hash
 * @property string $locale
 * @property array<string, mixed>|null $checkout what was typed at the checkout
 * @property string|null $order_id the order it became
 * @property string|null $coupon_code
 * @property CarbonImmutable|null $remind_from when a reminder may go, if the customer asked for one
 * @property string|null $email_hash of the address the reminder goes to
 * @property string|null $remind_token_hash
 * @property CarbonImmutable|null $reminded_at
 */
class Cart extends Model
{
    use HasUlids;

    protected $table = 'shop_carts';

    /** @var list<string> */
    protected $hidden = ['token_hash', 'checkout'];

    /** @return HasMany<CartItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['checkout' => 'encrypted:array', 'remind_from' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime'];
    }
}
