<?php

declare(strict_types=1);

namespace App\Shop\Custom;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A file a customer gave for a product made to order. Kept outside the
 * public folder; change it through CustomData.
 *
 * @property string $id
 * @property string|null $order_id null while it is only in a cart
 * @property string $path under storage/app/private
 * @property string $name what the customer called it
 * @property string $mime
 * @property int $size
 * @property CarbonImmutable $created_at
 */
class Upload extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $table = 'shop_uploads';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
