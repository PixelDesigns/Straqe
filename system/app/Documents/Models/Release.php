<?php

declare(strict_types=1);

namespace App\Documents\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One release of a document. The files of one are never changed, only its
 * label and its note; "seq" orders them, the label is free text.
 *
 * @property string $id
 * @property string $document_id
 * @property int $seq
 * @property string $label
 * @property string|null $note what changed
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
class Release extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $table = 'document_releases';

    /** @return HasMany<DocumentFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(DocumentFile::class, 'release_id')->orderBy('id');
    }

    /** "2.1", or the number of the release when it has no label. */
    public function version(): string
    {
        return $this->label === '' ? (string) $this->seq : $this->label;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['seq' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
