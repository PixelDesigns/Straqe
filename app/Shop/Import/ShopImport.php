<?php

declare(strict_types=1);

namespace App\Shop\Import;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int|null $user_id
 * @property string $name
 * @property string $path in storage/app/private
 * @property bool $gross the prices of the file are with VAT
 * @property string $status waiting, running, done or failed
 * @property int $total products
 * @property int $done
 * @property int $created
 * @property int $updated
 * @property int $images
 * @property list<string>|null $problems
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ShopImport extends Model
{
    use HasUlids;

    protected $table = 'shop_imports';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'waiting', 'total' => 0, 'done' => 0, 'created' => 0, 'updated' => 0, 'images' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['gross' => 'boolean', 'problems' => 'array', 'total' => 'integer', 'done' => 'integer', 'created' => 'integer', 'updated' => 'integer', 'images' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
