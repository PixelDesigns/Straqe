<?php

declare(strict_types=1);

namespace App\Shop\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What can be put into a cart. A simple product has one, with an empty choice.
 *
 * @property string $id
 * @property string $product_id
 * @property string $choice ids of the chosen option values, joined with "-"
 * @property string|null $sku
 * @property int|null $net_price in ten-thousandths (Price); null: cannot be bought
 * @property string|null $price_key the price of the price list it follows (App\Prices)
 * @property int|null $sale_price in ten-thousandths; counts while the product's sale is on and it is lower
 * @property int|null $sale_reference gross: the lowest of the 30 days before the sale began
 * @property int|null $gross_price what the customer pays, for the lists; kept by ProductService
 * @property int $stock
 * @property int|null $weight in grams
 * @property string|null $media_id
 * @property bool $enabled
 * @property int $position
 * @property-read Product $product
 */
class Variant extends Model
{
    use HasUlids;

    protected $table = 'shop_variants';

    /** @var array<string, mixed> */
    protected $attributes = ['choice' => '', 'stock' => 0, 'enabled' => true, 'position' => 0];

    /** The net price now: the sale price when the sale is on. */
    public function currentNet(): ?int
    {
        return $this->isOnSale() ? $this->sale_price : $this->net_price;
    }

    /** Begun (ProductService::turnSales) and not over yet; the end is kept to the minute. */
    public function isOnSale(): bool
    {
        return $this->hasSalePrice() && $this->product->sale_started_at !== null && $this->product->isSaleTime();
    }

    public function hasSalePrice(): bool
    {
        return $this->sale_price !== null && $this->net_price !== null && $this->sale_price < $this->net_price;
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['net_price' => 'integer', 'sale_price' => 'integer', 'sale_reference' => 'integer', 'gross_price' => 'integer', 'stock' => 'integer', 'weight' => 'integer', 'enabled' => 'boolean', 'position' => 'integer'];
    }
}
