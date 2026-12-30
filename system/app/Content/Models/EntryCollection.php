<?php

declare(strict_types=1);

namespace App\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A group of the entries of one type (D-191), only to find them in the admin.
 * Changed through Content\Entries\Collections.
 *
 * @property string $id
 * @property string $type_key
 * @property string|null $rule what it takes in by itself (CollectionRules)
 * @property string|null $name null: called by its rule
 * @property string $color one of COLORS
 */
class EntryCollection extends Model
{
    use HasUlids;

    /** Drawn by resources/js/lib/collections.ts, which has to know the same ones. */
    public const array COLORS = ['gray', 'red', 'orange', 'yellow', 'green', 'teal', 'blue', 'pink'];

    protected $guarded = [];

    public function title(): string
    {
        return $this->name ?? (string) __("content.collections.{$this->rule}");
    }
}
