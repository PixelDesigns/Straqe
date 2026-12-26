<?php

declare(strict_types=1);

namespace App\Builder\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A global class: a named style map, written as ".c-{name}".
 *
 * @property string $id
 * @property string $name
 * @property array<string, array<string, string>> $style
 * @property string|null $css
 * @property int $sort_order
 */
class StyleClass extends Model
{
    use HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = ['style' => '{}', 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['style' => 'array', 'sort_order' => 'integer'];
    }

    /** @return array{id: string, name: string, style: object, css: string|null} */
    public function toBuilder(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'style' => (object) $this->style, 'css' => $this->css];
    }
}
