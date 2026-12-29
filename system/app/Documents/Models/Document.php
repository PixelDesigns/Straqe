<?php

declare(strict_types=1);

namespace App\Documents\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the pages of a document share; its id is their translation group.
 * Changed only by the DocumentService.
 *
 * @property string $id
 * @property string|null $current_release_id
 * @property string $access one of DocumentAccess::ALL_KINDS
 * @property array<string, mixed>|null $access_data
 * @property bool $teaser its title is told to those who cannot open it
 * @property bool $acknowledge readers are asked to confirm that they read it
 * @property bool $history the earlier releases can be downloaded too
 * @property CarbonImmutable|null $valid_until the last day it is good for
 * @property string|null $warned
 * @property int $downloads
 * @property CarbonImmutable|null $released_at
 */
class Document extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    /** @var array<string, mixed> */
    protected $attributes = ['access' => 'all', 'teaser' => false, 'acknowledge' => false, 'history' => true, 'downloads' => 0];

    /** @return HasMany<Release, $this> the newest first */
    public function releases(): HasMany
    {
        return $this->hasMany(Release::class)->orderByDesc('seq');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['access_data' => 'array', 'teaser' => 'boolean', 'acknowledge' => 'boolean', 'history' => 'boolean', 'valid_until' => 'immutable_date', 'downloads' => 'integer', 'released_at' => 'immutable_datetime'];
    }
}
