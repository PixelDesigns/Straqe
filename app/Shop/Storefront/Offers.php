<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Core\Money\Price;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\ShopSettings;
use WeakMap;

/** The offers of the products, read once for each entry shown. */
final class Offers
{
    /** @var WeakMap<Entry, Offer|false> */
    private WeakMap $found;

    public function __construct(private readonly ShopSettings $shop, private readonly Locales $locales)
    {
        $this->found = new WeakMap;
    }

    /** @param list<Entry> $entries */
    public function prepare(array $entries): void
    {
        $missing = array_filter($entries, fn (Entry $entry): bool => ! isset($this->found[$entry]));

        if ($missing === []) {
            return;
        }

        $products = Product::query()->with('variants')->whereIn('translation_group', array_map(fn (Entry $entry): string => $entry->translation_group, $missing))->get()->keyBy('translation_group');

        foreach ($missing as $entry) {
            $product = $products[$entry->translation_group] ?? null;
            $this->found[$entry] = ($product === null ? null : $this->offer($product, $entry->locale)) ?? false;
        }
    }

    /** Null when it has no price: there is nothing to buy. */
    public function of(Entry $entry): ?Offer
    {
        $this->prepare([$entry]);

        return $this->found[$entry] ?: null;
    }

    private function offer(Product $product, string $locale): ?Offer
    {
        $currency = $this->shop->currency();
        $rate = $this->shop->rate($product->vat);
        $default = $this->locales->default();
        $options = [];
        $names = [];
        $looks = [];

        foreach ($product->options ?? [] as $place => $option) {
            $options[] = Product::nameIn($option['name'], $locale, $default);

            foreach ($option['values'] as $value) {
                $name = $names[$value['id']] = Product::nameIn($value['name'], $locale, $default);

                if (($option['look'] ?? 'list') !== 'list') {
                    $looks[$place] ??= ['look' => $option['look'], 'values' => []];
                    $looks[$place]['values'][$name] = ['color' => $value['color'] ?? null, 'image' => $value['image'] ?? null];
                }
            }
        }

        $product->variants->each(fn (Variant $variant) => $variant->setRelation('product', $product));
        $variants = array_values($product->variants->filter(fn (Variant $variant): bool => $variant->enabled && $variant->net_price !== null)
            ->map(fn (Variant $variant): OfferVariant => new OfferVariant(
                id: $variant->id,
                values: array_map(fn (string $id): string => $names[$id] ?? $id, $variant->choice === '' ? [] : explode('-', $variant->choice)),
                sku: $variant->sku,
                net: (int) $variant->currentNet(),
                gross: Price::gross((int) $variant->currentNet(), $rate, $currency),
                stock: $product->track_stock ? $variant->stock : null,
                media: $variant->media_id,
                was: $variant->isOnSale() && $variant->sale_reference > Price::gross((int) $variant->currentNet(), $rate, $currency) ? $variant->sale_reference : null,
            ))->all());

        $fields = array_map(fn (array $field): array => [...$field, 'label' => Product::nameIn($field['label'], $locale, $default)], $product->fields ?? []);

        return $variants === [] ? null : new Offer($product->translation_group, $currency, $locale, $options, $variants, $fields, $looks);
    }
}
