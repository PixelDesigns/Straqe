<?php

declare(strict_types=1);

namespace App\Shop\Coupons;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $code in capitals
 * @property string $kind percent, fixed or shipping
 * @property int|null $percent
 * @property int|null $amount gross, in ten-thousandths
 * @property int|null $min_total gross, of the goods
 * @property int|null $max_uses
 * @property int $used by the orders not cancelled
 * @property bool $once_per_email
 * @property bool $not_on_sale items on sale are left out of it
 * @property list<string>|null $categories translation groups of product categories
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $enabled
 * @property string|null $note
 * @property CarbonImmutable $created_at
 */
class Coupon extends Model
{
    use HasUlids;

    public const array KINDS = ['percent', 'fixed', 'shipping'];

    protected $table = 'shop_coupons';

    /** @var array<string, mixed> */
    protected $attributes = ['used' => 0, 'once_per_email' => false, 'not_on_sale' => false, 'enabled' => true];

    /** "nyar 10" → "NYAR10": typed by the customer as it comes. */
    public static function normalize(string $code): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $code));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'percent' => 'integer', 'amount' => 'integer', 'min_total' => 'integer', 'max_uses' => 'integer', 'used' => 'integer',
            'once_per_email' => 'boolean', 'not_on_sale' => 'boolean', 'enabled' => 'boolean', 'categories' => 'array', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }
}
