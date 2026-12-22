<?php

declare(strict_types=1);

namespace App\Rendering\Performance;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $path
 * @property string $device desktop or mobile
 * @property int $score 0–100, our own scale (resources/js/lib/performance.ts)
 * @property array<string, mixed> $measurement
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 */
class PerformanceCheck extends Model
{
    use HasUlids;

    public const array DEVICES = ['mobile', 'desktop'];

    /** Of one page on one device: enough to see where it goes. */
    public const int KEPT = 10;

    public const null UPDATED_AT = null;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['score' => 'integer', 'measurement' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
