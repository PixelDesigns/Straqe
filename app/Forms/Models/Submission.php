<?php

declare(strict_types=1);

namespace App\Forms\Models;

use App\Core\Leads\LeadSources;
use App\Core\Payments\Payments;
use App\Forms\FormPayments;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a visitor sent with a form. Kept until someone deletes it (D-082).
 *
 * @property string $id
 * @property string $form_id
 * @property list<array{key: string, label: string, type: string, value: string|list<string>, parts?: array{last: string, first: string}}> $data
 * @property string|null $search the answers as plain text, for the search of the list
 * @property string|null $page
 * @property string|null $locale the language of the page it was sent from
 * @property string|null $newsletter pending, ok or "error|message" (D-086)
 * @property string|null $pay_token of the visitor's page (FormPayments)
 * @property string|null $pay_gateway
 * @property int|null $pay_amount
 * @property string|null $pay_currency
 * @property string|null $pay_status pending, paid or refunded; null: nothing to pay
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $read_at
 * @property bool $starred
 * @property CarbonImmutable $created_at
 * @property-read Form $form
 * @property-read Collection<int, SubmissionFile> $files
 */
class Submission extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $table = 'form_submissions';

    protected $guarded = [];

    /** @return BelongsTo<Form, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** @return HasMany<SubmissionFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(SubmissionFile::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array', 'starred' => 'boolean', 'read_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime', 'pay_amount' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        // Where it came from and its payments go with it.
        static::deleted(function (self $submission): void {
            app(LeadSources::class)->forget('form', [$submission->id]);
            app(Payments::class)->forget(FormPayments::TYPE, [$submission->id]);
        });
    }
}
