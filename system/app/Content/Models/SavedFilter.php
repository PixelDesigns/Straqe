<?php

declare(strict_types=1);

namespace App\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A filter of a list kept under a name (D-182): of one user, or of everybody.
 *
 * @property string $id
 * @property int|null $user_id null: everybody sees it
 * @property string $type_key
 * @property string $name
 * @property array<string, string|int> $filters only what differs from the plain list
 */
class SavedFilter extends Model
{
    use HasUlids;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'filters' => 'array'];
    }
}
