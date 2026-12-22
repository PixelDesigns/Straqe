<?php

declare(strict_types=1);

namespace App\Api;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A key of the public API (M10.6). The key itself is shown once, when it is
 * made; only its SHA-256 hash is kept, and its start to tell keys apart.
 *
 * @property string $id
 * @property string $name
 * @property string $hash
 * @property string $prefix
 * @property int|null $created_by
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $created_at
 */
class ApiKey extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $guarded = [];

    /** @return array{0: self, 1: string} the stored key and the key itself */
    public static function issue(string $name, ?int $userId): array
    {
        $key = 'cms_'.Str::random(40);
        $stored = self::query()->forceCreate([
            'name' => $name,
            'hash' => hash('sha256', $key),
            'prefix' => substr($key, 0, 10),
            'created_by' => $userId,
            'created_at' => now(),
        ]);

        return [$stored, $key];
    }

    public static function findByKey(string $key): ?self
    {
        return $key === '' ? null : self::query()->where('hash', hash('sha256', $key))->first();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_used_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
