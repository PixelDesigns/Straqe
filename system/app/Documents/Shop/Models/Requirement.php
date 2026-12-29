<?php

declare(strict_types=1);

namespace App\Documents\Shop\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Every product (of a category) needs a document of this type.
 *
 * @property string $id
 * @property string $type_id the group of the document type's translations
 * @property string|null $category_id the group of the product category's; null: every product
 */
class Requirement extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'document_requirements';
}
