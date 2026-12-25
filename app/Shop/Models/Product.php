<?php

declare(strict_types=1);

namespace App\Shop\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the shop knows about a product, shared by its entries in every
 * language. Change it through ProductService.
 *
 * @property string $id
 * @property string $translation_group
 * @property string $kind one of KINDS
 * @property string|null $vat key of a rate in the shop's settings
 * @property bool $track_stock
 * @property bool $no_withdrawal made to order, or a hygiene product: no right to withdraw
 * @property list<array{id: string, name: array<string, string>, look?: string, values: list<array{id: string, name: array<string, string>, color?: string|null, image?: string|null}>}>|null $options names by language; look is one of LOOKS
 * @property list<array{media: string}>|null $downloads protected files of the media library, for "download"
 * @property int|null $download_days null for the shop's own
 * @property int|null $download_count null for the shop's own
 * @property CarbonImmutable|null $sale_from
 * @property CarbonImmutable|null $sale_until
 * @property CarbonImmutable|null $sale_started_at when the sale began; null while there is none
 * @property list<array{id: string, type: string, required: bool, label: array<string, string>}>|null $fields what the customer gives, labels by language
 */
class Product extends Model
{
    use HasUlids;

    public const array KINDS = ['physical', 'service', 'download'];

    /** What a customer can give for a product made to order. */
    public const array FIELD_TYPES = ['text', 'textarea', 'file'];

    /** How an option is chosen on the product's page: a drop-down list, buttons, or swatches of colour or picture. */
    public const array LOOKS = ['list', 'buttons', 'swatches'];

    protected $table = 'shop_products';

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'physical', 'track_stock' => false, 'no_withdrawal' => false];

    /**
     * A name of an option in a language; in the site's own when it is not translated.
     *
     * @param  array<string, string>  $names
     */
    public static function nameIn(array $names, string $locale, string $default): string
    {
        return $names[$locale] ?? $names[$default] ?? (array_values($names)[0] ?? '');
    }

    /** Within its time window (no window: always); a variant is on sale when it also has a lower sale price. */
    public function isSaleTime(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return ($this->sale_from === null || $this->sale_from->lte($at)) && ($this->sale_until === null || $this->sale_until->gt($at));
    }

    /** @return HasMany<Variant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class)->orderBy('position');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['track_stock' => 'boolean', 'no_withdrawal' => 'boolean', 'options' => 'array', 'downloads' => 'array', 'fields' => 'array', 'download_days' => 'integer', 'download_count' => 'integer', 'sale_from' => 'datetime', 'sale_until' => 'datetime', 'sale_started_at' => 'datetime'];
    }
}
