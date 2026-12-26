<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One backup of the site (M14): made step by step by RunBackup, kept as a
 * ZIP outside the public folder.
 *
 * @property string $id
 * @property string $kind
 * @property string $status
 * @property string|null $file
 * @property int|null $size
 * @property array<string, mixed>|null $state
 * @property array<string, array<string, mixed>>|null $remote
 * @property string|null $error
 * @property int|null $created_by
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $creator
 */
final class Backup extends Model
{
    use HasUlids;

    public const string MANUAL = 'manual';

    public const string SCHEDULED = 'scheduled';

    public const string SAFETY = 'safety';

    /** Brought from a computer (M14.2). */
    public const string UPLOADED = 'uploaded';

    protected $fillable = ['kind', 'status', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['state' => 'array', 'remote' => 'array', 'finished_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'size' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['pending', 'running'], true);
    }
}
