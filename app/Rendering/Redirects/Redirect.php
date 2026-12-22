<?php

declare(strict_types=1);

namespace App\Rendering\Redirects;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A redirect rule (Settings → Redirects): an old address and where it leads.
 *
 * @property string $id
 * @property string $source
 * @property bool $prefix
 * @property string $target
 * @property int $status
 * @property int $hits
 * @property CarbonImmutable|null $last_hit_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Redirect extends Model
{
    use HasUlids;

    protected $fillable = ['source', 'prefix', 'target', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'prefix' => 'boolean',
            'status' => 'integer',
            'hits' => 'integer',
            'last_hit_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
