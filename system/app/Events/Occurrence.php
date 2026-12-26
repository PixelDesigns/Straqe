<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Models\Entry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time an event is held, in UTC.
 *
 * @property int $id
 * @property string $entry_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at not included; for a whole day the midnight after it
 * @property bool $all_day
 * @property bool $cancelled
 * @property-read Entry|null $entry
 */
class Occurrence extends Model
{
    protected $table = 'event_occurrences';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'all_day' => 'boolean', 'cancelled' => 'boolean'];
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
