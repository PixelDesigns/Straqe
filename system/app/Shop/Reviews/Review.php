<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Shop\Orders\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a visitor or a customer says of a product. Changed only by ReviewService.
 *
 * @property string $id
 * @property string $product_group the group of the product's pages
 * @property string|null $order_id
 * @property bool $verified bought here; it stays when the order goes
 * @property string $name as it is shown
 * @property string|null $email of the order
 * @property int $rating 1 to 5
 * @property string|null $body
 * @property string|null $reply of the shop
 * @property string $status
 * @property string $locale
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $approved_at
 * @property-read Order|null $order
 * @property-read Collection<int, ReviewPhoto> $photos
 */
class Review extends Model
{
    use HasUlids;

    public const string PENDING = 'pending';

    public const string APPROVED = 'approved';

    public const string SPAM = 'spam';

    public $timestamps = false;

    protected $table = 'shop_reviews';

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<ReviewPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ReviewPhoto::class)->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['verified' => 'boolean', 'rating' => 'integer', 'created_at' => 'datetime', 'approved_at' => 'datetime'];
    }
}
