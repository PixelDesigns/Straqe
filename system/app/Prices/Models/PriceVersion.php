<?php

declare(strict_types=1);

namespace App\Prices\Models;

use App\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The whole price list as it was at a time; without a date it is the draft.
 *
 * @property string $id
 * @property string $currency
 * @property list<array{id: string, name: array<string, string>, items: list<array{id: string, name: array<string, string>, amount: string|null, from: bool, unit: array<string, string>, note: array<string, string>, instead: array<string, string>}>}> $items
 * @property int|null $user_id
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $user
 */
class PriceVersion extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['items' => 'array', 'published_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
