<?php

declare(strict_types=1);

namespace App\Booking\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string|null $service_id
 * @property string|null $staff_id
 * @property string|null $location_id
 * @property string|null $session_id
 * @property string|null $series_id
 * @property string $service_name as it was called then
 * @property string $kind one of Service::KINDS
 * @property string $status one of STATUSES
 * @property CarbonImmutable|null $starts_at null for a request
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $blocks_from
 * @property CarbonImmutable|null $blocks_to
 * @property bool $holds nobody else can have its time
 * @property int $units
 * @property int $people
 * @property int|null $queue_number
 * @property CarbonImmutable|null $wanted_day
 * @property string|null $wanted_part
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string|null $note
 * @property string|null $admin_note
 * @property string $locale
 * @property int|null $price altogether, in ten-thousandths
 * @property int $due to pay online
 * @property int $paid
 * @property string|null $currency
 * @property string|null $gateway
 * @property CarbonImmutable|null $expires_at until when an unpaid one keeps its time
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable $created_at
 * @property-read Service|null $service
 * @property-read Staff|null $staff
 * @property-read Location|null $location
 */
class Booking extends Model
{
    use HasUlids;

    /** Waits for the site; waits for the money; settled; it was held; called off. */
    public const array STATUSES = ['pending', 'unpaid', 'confirmed', 'completed', 'cancelled'];

    public const array OPEN = ['pending', 'unpaid', 'confirmed'];

    /** @var array<string, mixed> */
    protected $attributes = ['units' => 1, 'people' => 1, 'holds' => false, 'phone' => '', 'due' => 0, 'paid' => 0];

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** What both sides can refer to. */
    public function number(): string
    {
        return 'B-'.strtoupper(substr($this->id, -8));
    }

    /**
     * Those that keep their time or place now; an unpaid one only until it runs out.
     *
     * @param  Builder<Booking>  $bookings
     */
    #[Scope]
    protected function taking(Builder $bookings): void
    {
        $bookings->where('holds', true)->where(fn (Builder $some) => $some->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'blocks_from' => 'immutable_datetime', 'blocks_to' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'wanted_day' => 'immutable_date', 'holds' => 'boolean', 'units' => 'integer', 'people' => 'integer', 'queue_number' => 'integer', 'price' => 'integer', 'due' => 'integer', 'paid' => 'integer',
        ];
    }
}
