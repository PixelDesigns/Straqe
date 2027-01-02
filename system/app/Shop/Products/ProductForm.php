<?php

declare(strict_types=1);

namespace App\Shop\Products;

use App\Content\Fields\MediaLibrary;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Core\Money\Price;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use App\Shop\Extensions\ShopExtensions;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\ShopSettings;
use Illuminate\Database\Eloquent\Collection;

/** What the product panel of the editor and the list of products show. */
final readonly class ProductForm
{
    public function __construct(private ShopSettings $shop, private Locales $locales, private MediaLibrary $media, private SiteTime $time, private ShopExtensions $extensions) {}

    /** @return array<string, mixed> */
    public function data(Entry $entry): array
    {
        $product = ProductService::of($entry);
        $variants = $product === null ? new Collection : $product->variants;
        $rates = $this->shop->rates();
        $media = ProductService::pictures($product);

        return [
            'values' => [
                'kind' => $product->kind ?? 'physical',
                // A deleted rate counts as the first one (ShopSettings::rate).
                'vat' => in_array($product->vat ?? '', array_column($rates, 'key'), true) ? $product?->vat : $rates[0]['key'],
                'track_stock' => $product->track_stock ?? false,
                'no_withdrawal' => $product->no_withdrawal ?? false,
                'downloads' => array_column($product->downloads ?? [], 'media'),
                'download_days' => $product?->download_days,
                'sale_from' => $product?->sale_from === null ? null : $this->time->toInput($product->sale_from),
                'sale_until' => $product?->sale_until === null ? null : $this->time->toInput($product->sale_until),
                'download_count' => $product?->download_count,
                'fields' => array_map(fn (array $field): array => [...$field, 'label' => Product::nameIn($field['label'], $entry->locale, $this->locales->default())], $product->fields ?? []),
                'options' => array_map(fn (array $option): array => [
                    'id' => $option['id'],
                    'name' => Product::nameIn($option['name'], $entry->locale, $this->locales->default()),
                    'look' => $option['look'] ?? 'list',
                    'values' => array_map(fn (array $value): array => ['id' => $value['id'], 'name' => Product::nameIn($value['name'], $entry->locale, $this->locales->default()), 'color' => $value['color'] ?? null, 'image' => $value['image'] ?? null], $option['values']),
                ], $product->options ?? []),
                'variants' => $variants->map(fn (Variant $variant): array => [
                    'id' => $variant->id,
                    'values' => $variant->choice === '' ? [] : explode('-', $variant->choice),
                    'sku' => $variant->sku,
                    'price' => $variant->net_price === null ? null : Price::decimal($variant->net_price),
                    'price_key' => $variant->price_key,
                    'sale_price' => $variant->sale_price === null ? null : Price::decimal($variant->sale_price),
                    'stock' => $variant->stock,
                    'stock_before' => $variant->stock,
                    'weight' => $variant->weight,
                    'media' => $variant->media_id,
                    'enabled' => $variant->enabled,
                ])->values()->all(),
            ],
            'media' => (object) $this->media->summaries([...$media, ...array_column($product->downloads ?? [], 'media')]),
            'downloadDefaults' => $this->shop->downloads(),
            // Begun: since when, and the lowest prices of the 30 days before it, shown beside it.
            'sale' => $product?->sale_started_at === null ? null : ['started' => $this->time->toInput($product->sale_started_at), 'references' => (object) $variants->filter(fn (Variant $variant): bool => $variant->sale_reference !== null)->mapWithKeys(fn (Variant $variant): array => [$variant->id => Price::format((int) $variant->sale_reference, $this->shop->currency())])->all()],
            'fieldTypes' => Product::FIELD_TYPES,
            'kinds' => Product::KINDS,
            'rates' => $rates,
            'currency' => $this->shop->currency(),
            'prices' => $this->extensions->priceChoices(),
            'exempt' => $this->shop->isExempt(),
            'url' => route('shop.products.update', $entry->id, false),
        ];
    }

    /**
     * The shop's columns of the product list.
     *
     * @param  list<Entry>  $entries
     * @return array<string, array<string, string>> by entry id
     */
    public function columns(array $entries): array
    {
        $products = Product::query()->with('variants')->whereIn('translation_group', array_map(fn (Entry $entry): string => $entry->translation_group, $entries))->get()->keyBy('translation_group');
        $rows = [];

        foreach ($entries as $entry) {
            $product = $products[$entry->translation_group] ?? null;

            if ($product !== null) {
                $rows[$entry->id] = [
                    'shop_price' => $this->priceRange($product),
                    'shop_stock' => $this->stock($product),
                    'shop_sku' => $product->variants->count() === 1 ? (string) $product->variants[0]->sku : '',
                ];
            }
        }

        return $rows;
    }

    private function priceRange(Product $product): string
    {
        $currency = $this->shop->currency();
        $rate = $this->shop->rate($product->vat);
        $prices = $product->variants->where('enabled', true)->whereNotNull('net_price')
            ->map(fn (Variant $variant): int => Price::gross((int) $variant->net_price, $rate, $currency));

        if ($prices->isEmpty()) {
            return (string) __('shop.no_price');
        }

        $lowest = Price::format((int) $prices->min(), $currency);
        $highest = Price::format((int) $prices->max(), $currency);

        return $lowest === $highest ? $lowest : "{$lowest} – {$highest}";
    }

    private function stock(Product $product): string
    {
        if (! $product->track_stock) {
            return '';
        }

        $variants = $product->variants->where('enabled', true);
        $sum = Value::int($variants->sum('stock'));
        $out = $variants->filter(fn (Variant $variant): bool => $variant->stock <= 0)->count();

        return match (true) {
            $out === $variants->count() => (string) __('shop.stock_out'),
            $out > 0 => (string) __('shop.stock_some_out', ['count' => $sum, 'out' => $out]),
            $variants->contains(fn (Variant $variant): bool => $variant->stock <= $this->shop->lowStock()) => (string) __('shop.stock_low', ['count' => $sum]),
            default => (string) $sum,
        };
    }
}
