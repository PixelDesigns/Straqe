<?php

declare(strict_types=1);

namespace App\Documents\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * The file of a release in one language. Never overwritten.
 *
 * @property string $id
 * @property string $document_id
 * @property string $release_id
 * @property string $language
 * @property string $path under the DocumentStorage's folder
 * @property string $name what the visitor saves it as
 * @property string $extension
 * @property int $size
 * @property string $checksum
 * @property int $crc
 * @property CarbonImmutable $created_at
 */
class DocumentFile extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $hidden = ['path'];

    /** The browser can show it by itself. */
    public function isViewable(): bool
    {
        return $this->extension === 'pdf';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer', 'crc' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
