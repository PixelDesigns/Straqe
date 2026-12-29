<?php

declare(strict_types=1);

namespace App\Media\Models;

use App\Core\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An earlier file of a media that was replaced (D-182).
 *
 * @property string $id
 * @property string $media_id
 * @property string $path under the folder of the versions (MediaVersions)
 * @property string $original_name
 * @property string $extension
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property int|null $replaced_by
 * @property Carbon $created_at when it was replaced
 * @property-read User|null $replacer
 */
class MediaVersion extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function replacer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replaced_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }
}
