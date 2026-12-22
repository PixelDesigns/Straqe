<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\Views\Listing;
use App\Content\Views\TypeView;
use App\Shop\Pricing\Price;
use App\Shop\ShopSettings;
use Closure;

/** The products on the public pages (M15.2). */
final readonly class ProductView implements TypeView
{
    public function __construct(
        private Offers $offers,
        private ProductMarkup $markup,
        private ProductFilter $filter,
        private ShopSettings $shop,
        private MediaLibrary $media,
    ) {}

    public function prepare(array $entries): void
    {
        $this->offers->prepare($entries);
    }

    public function sources(bool $whole): array
    {
        $text = ['price', ...($this->shop->showsNet() ? ['net_price'] : []), 'sku', 'stock'];

        return [
            ...array_map(fn (string $key): array => ['key' => "shop.{$key}", 'label' => (string) __("shop.sources.{$key}"), 'kind' => 'text'], $text),
            ...array_map(fn (string $key): array => ['key' => "shop.{$key}", 'label' => (string) __("shop.sources.{$key}"), 'kind' => 'module'], ['price_box', ...($whole ? ['gallery', 'buy'] : [])]),
        ];
    }

    public function values(Entry $entry, bool $whole): array
    {
        $offer = $this->offers->of($entry);
        $single = $offer !== null && count($offer->variants) === 1 ? $offer->variants[0] : null;
        $text = fn (string $value): array => ['kind' => 'text', 'value' => $value];
        $html = fn (string $value): array => ['kind' => 'module', 'value' => $value];

        return [
            'shop.price' => $text($offer?->price() ?? ''),
            'shop.net_price' => $text($offer !== null && $this->shop->showsNet() ? $offer->netPrice() : ''),
            'shop.sku' => $text((string) $single?->sku),
            'shop.stock' => $text(match (true) {
                $offer === null => '',
                $single !== null => $this->markup->stock($single),
                default => (string) __($offer->isAvailable() ? 'shop_public.in' : 'shop_public.out'),
            }),
            'shop.price_box' => $html($offer === null ? '' : $this->markup->price($offer)),
            // In a list the picture is the Image element's, and nothing is picked there.
            'shop.gallery' => $html($whole ? $this->markup->gallery($entry) : ''),
            'shop.buy' => $html($whole && $offer !== null ? $this->markup->buy($offer) : ''),
        ];
    }

    public function listSources(): array
    {
        return [['key' => 'shop.filter', 'label' => (string) __('shop.sources.filter'), 'kind' => 'module']];
    }

    public function listValues(string $address, ?string $termId, Listing $listing): array
    {
        return ['shop.filter' => ['kind' => 'module', 'value' => $this->filter->markup($address, $termId, $listing)]];
    }

    public function listing(array $query): Listing
    {
        return $this->filter->listing($query);
    }

    public function page(Entry $entry): array
    {
        return ['html' => $this->markup->page($entry, $this->offers->of($entry)), 'fields' => [ProductMarkup::IMAGES, ProductMarkup::SUMMARY]];
    }

    public function cards(array $entries): string
    {
        $this->prepare($entries);

        return $this->markup->cards($entries, $this->offers->of(...));
    }

    public function schema(Entry $entry, string $url, Closure $absolute): ?array
    {
        $offer = $this->offers->of($entry);

        if ($offer === null) {
            return null;
        }

        $ids = ReferenceField::ids($entry->fields[ProductMarkup::IMAGES] ?? null);
        $pictures = $this->media->pictures($ids, $entry->locale);
        $images = array_map($absolute, array_column(array_filter(array_map(fn (string $id): ?array => $pictures[$id] ?? null, $ids)), 'url'));
        $summary = $entry->fields[ProductMarkup::SUMMARY] ?? null;
        $single = count($offer->variants) === 1 ? $offer->variants[0] : null;
        $about = ['priceCurrency' => $offer->currency, 'availability' => 'https://schema.org/'.($offer->isAvailable() ? 'InStock' : 'OutOfStock'), 'url' => $url];

        return [
            '@type' => 'Product',
            '@id' => $url.'#product',
            'name' => $entry->title,
            'url' => $url,
            ...(is_string($summary) && $summary !== '' ? ['description' => $summary] : []),
            ...($images === [] ? [] : ['image' => $images]),
            ...($single?->sku === null ? [] : ['sku' => $single->sku]),
            'offers' => $single !== null
                ? ['@type' => 'Offer', 'price' => Price::decimal($single->gross), ...$about]
                : ['@type' => 'AggregateOffer', 'lowPrice' => Price::decimal($offer->lowest()), 'highPrice' => Price::decimal($offer->highest()), 'offerCount' => count($offer->variants), ...$about],
        ];
    }

    public function api(Entry $entry): array
    {
        $offer = $this->offers->of($entry);

        return ['product' => $offer === null ? null : [
            'currency' => $offer->currency,
            'options' => $offer->options,
            // How many there are is the shop's own business.
            'variants' => array_map(fn (OfferVariant $variant): array => [
                'id' => $variant->id,
                'values' => $variant->values,
                'sku' => $variant->sku,
                'price' => Price::decimal($variant->gross),
                'in_stock' => $variant->isAvailable(),
            ], $offer->variants),
        ]];
    }
}
