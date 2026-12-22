<?php

declare(strict_types=1);

namespace App\Media\Models;

use App\Core\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $folder_id
 * @property string $path
 * @property string $filename
 * @property string $original_name
 * @property string $extension
 * @property string $mime
 * @property MediaKind $kind
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property string $checksum
 * @property array<string, string> $alt
 * @property array<string, string> $title
 * @property array<string, string> $caption
 * @property float|null $focal_x
 * @property float|null $focal_y
 * @property MediaStatus $status
 * @property bool $protected in a protected folder: the files are kept outside the public folder (M11.4)
 * @property array{sizes?: array<string, array{width: int, height: int, files: array<string, string>}>, pending?: list<string>, note?: string} $variants
 * @property string $search_text
 * @property int|null $uploaded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int|null $usages_count
 */
class Media extends Model
{
    use HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = ['alt' => '{}', 'title' => '{}', 'caption' => '{}', 'variants' => '{}', 'search_text' => ''];

    /** @return BelongsTo<MediaFolder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return $this->kind === MediaKind::Image;
    }

    /** Text in the given language, or in any other when it is missing. */
    public function text(string $attribute, string $locale): string
    {
        /** @var array<string, string> $values */
        $values = $this->getAttribute($attribute);

        return $values[$locale] ?? (string) (array_values(array_filter($values))[0] ?? '');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'status' => MediaStatus::class,
            'protected' => 'boolean',
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'alt' => 'array',
            'title' => 'array',
            'caption' => 'array',
            'focal_x' => 'float',
            'focal_y' => 'float',
            'variants' => 'array',
        ];
    }
}
