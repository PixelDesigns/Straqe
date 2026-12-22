<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Shop\Models\Variant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $order_id
 * @property string $kind item, shipping or payment
 * @property string|null $variant_id null when the variant is gone by now
 * @property string $name
 * @property string $variant
 * @property string|null $sku
 * @property int $quantity
 * @property int $unit_net
 * @property int $unit_gross
 * @property int $vat_rate
 * @property string $vat_name
 * @property int $line_net
 * @property int $line_gross
 * @property bool $no_withdrawal
 * @property bool|null $stock_taken whether it is out of the stock now; null in orders from before this was kept
 * @property string $product_kind physical, service or download
 * @property list<array{id: string, type: string, label: string, value: string, upload?: string}>|null $custom what the customer gave for it
 * @property-read Variant|null $variantModel
 */
class OrderLine extends Model
{
    public $timestamps = false;

    protected $table = 'shop_order_lines';

    /**
     * The variant itself, while it is there; "variant" is the name it had.
     *
     * @return BelongsTo<Variant, $this>
     */
    public function variantModel(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_id');
    }

    /** A discount is taken off: the amounts are kept positive, the sign is here. */
    public function sign(): int
    {
        return $this->kind === 'discount' ? -1 : 1;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['no_withdrawal' => 'boolean', 'stock_taken' => 'boolean', 'custom' => 'array', ...array_fill_keys(['quantity', 'unit_net', 'unit_gross', 'vat_rate', 'line_net', 'line_gross'], 'integer')];
    }
}
