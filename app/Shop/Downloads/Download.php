<?php

declare(strict_types=1);

namespace App\Shop\Downloads;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A bought file, by its secret link. Change it through Downloads.
 *
 * @property string $id
 * @property string $order_id
 * @property string $media_id a protected file of the media library
 * @property string $name
 * @property string $token
 * @property int $count downloaded so many times
 * @property int $max_count
 * @property CarbonImmutable $expires_at
 */
class Download extends Model
{
    use HasUlids;

    protected $table = 'shop_downloads';

    /** @var list<string> */
    protected $hidden = ['token'];

    public function isUsable(): bool
    {
        return $this->count < $this->max_count && $this->expires_at->isFuture();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['count' => 'integer', 'max_count' => 'integer', 'expires_at' => 'datetime'];
    }
}
