<?php

declare(strict_types=1);

namespace App\Documents\Shop\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * What a document is about: a product, a variant, or a category of products.
 *
 * @property string $id
 * @property string $document_id
 * @property string $target one of TARGETS
 * @property string $target_id the group of the product's or the category's translations, or the variant
 * @property bool $excluded
 */
class DocumentProduct extends Model
{
    use HasUlids;

    public const string PRODUCT = 'product';

    public const string VARIANT = 'variant';

    public const string CATEGORY = 'category';

    public const array TARGETS = [self::PRODUCT, self::VARIANT, self::CATEGORY];

    public $timestamps = false;

    protected $table = 'document_products';

    /** @var array<string, mixed> */
    protected $attributes = ['excluded' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['excluded' => 'boolean'];
    }
}
