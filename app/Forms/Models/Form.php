<?php

declare(strict_types=1);

namespace App\Forms\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A form of the site; only FormService changes it.
 *
 * @property string $id
 * @property string $locale
 * @property string $translation_group
 * @property string $name
 * @property list<array<string, mixed>> $fields FormDefinition::fields()
 * @property array<string, mixed> $settings FormDefinition::settings()
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Form extends Model
{
    use HasUlids;

    protected $fillable = ['name', 'locale', 'translation_group', 'fields', 'settings'];

    /** @return HasMany<Submission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fields' => 'array', 'settings' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
