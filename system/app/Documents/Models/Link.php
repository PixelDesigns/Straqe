<?php

declare(strict_types=1);

namespace App\Documents\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A way to one document for somebody without an account, until a day.
 *
 * @property string $id
 * @property string $document_id
 * @property string $note who it is for
 * @property string|null $email where it was sent
 * @property string $locale
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property int $uses
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
class Link extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $table = 'document_links';

    /** @var array<string, mixed> */
    protected $attributes = ['uses' => 0, 'note' => ''];

    public function isOpen(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'uses' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
