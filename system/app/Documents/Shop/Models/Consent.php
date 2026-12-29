<?php

declare(strict_types=1);

namespace App\Documents\Shop\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A customer asked to hear of new releases of the documents of what they bought.
 *
 * @property string $id
 * @property string $order_id
 * @property string $email
 * @property string $locale
 * @property CarbonImmutable $created_at
 */
class Consent extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $table = 'document_consents';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
