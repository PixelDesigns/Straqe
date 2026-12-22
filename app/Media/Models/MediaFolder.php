<?php

declare(strict_types=1);

namespace App\Media\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string|null $parent_id
 * @property string $name
 * @property bool $protected its files (and those of the folders inside) only for signed-in users (M11.4)
 * @property int $sort_order
 */
class MediaFolder extends Model
{
    use HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = ['sort_order' => 0];

    /** @return HasMany<MediaFolder, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(MediaFolder::class, 'parent_id');
    }

    /** @return HasMany<Media, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'folder_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'protected' => 'boolean'];
    }
}
