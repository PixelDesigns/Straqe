<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id also the name of its file
 * @property string $review_id
 * @property string $extension
 * @property int $width
 * @property int $height
 * @property-read Review $review
 */
class ReviewPhoto extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'shop_review_photos';

    /** @return BelongsTo<Review, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer'];
    }
}
