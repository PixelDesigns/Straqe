<?php

declare(strict_types=1);

namespace App\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $id
 * @property string $taxonomy
 * @property string|null $parent_id
 * @property string $locale
 * @property string $translation_group
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property array<string, mixed> $fields
 * @property int $sort_order
 * @property int|null $entries_count
 */
class Term extends Model
{
    use HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = ['fields' => '{}', 'sort_order' => 0];

    /** @return BelongsToMany<Entry, $this> */
    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(Entry::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fields' => 'array', 'sort_order' => 'integer'];
    }
}
