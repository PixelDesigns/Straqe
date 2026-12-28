<?php

declare(strict_types=1);

namespace App\Content\Models;

use App\Core\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $entry_id
 * @property int|null $user_id
 * @property RevisionKind $kind
 * @property array{title: string, slug: string, status: string, parent_id: string|null, template: string|null, fields: array<string, mixed>, blocks: list<mixed>|null, terms: array<string, list<string>>, seo?: array<string, mixed>|null, page?: array<string, mixed>|null, builder?: bool} $snapshot
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class EntryRevision extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => RevisionKind::class, 'snapshot' => 'array', 'created_at' => 'datetime'];
    }

    /** An autosave of the builder, which only changes the element tree. */
    public function isBuilderAutosave(): bool
    {
        return ($this->snapshot['builder'] ?? false) === true;
    }
}
