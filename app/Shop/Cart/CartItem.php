<?php

declare(strict_types=1);

namespace App\Shop\Cart;

use App\Shop\Models\Variant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $cart_id
 * @property string $variant_id
 * @property int $quantity
 * @property list<array{id: string, type: string, label: string, value: string, upload?: string}>|null $custom what the customer gave for it (M15.9)
 * @property string $custom_hash
 * @property-read Variant $variant
 */
class CartItem extends Model
{
    public $timestamps = false;

    protected $table = 'shop_cart_items';

    /** @return BelongsTo<Variant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'custom' => 'array'];
    }
}
