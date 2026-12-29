<?php

declare(strict_types=1);

namespace App\Documents\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody said they read a file. One of another release asks again.
 *
 * @property string $id
 * @property string $document_id
 * @property string $release_id
 * @property string $file_id
 * @property string $reader Person::key(), or "link:" and the id of the link
 * @property string $name
 * @property string|null $email
 * @property CarbonImmutable $created_at
 * @property-read Release $release
 * @property-read DocumentFile $file
 */
class Acknowledgement extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $table = 'document_acknowledgements';

    /** @return BelongsTo<Release, $this> */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    /** @return BelongsTo<DocumentFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(DocumentFile::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
