<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\Views\Listing;
use App\Content\Views\TypeView;
use App\Core\Money\Price;
use App\Shop\Reviews\Ratings;
use App\Shop\Reviews\Review;
use App\Shop\Reviews\ReviewMarkup;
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
        private Ratings $ratings,
        private ReviewMarkup $reviews,
    ) {}

    public function prepare(array $entries): void
    {
        $this->offers->prepare($entries);
        $this->ratings->prepare(array_values(array_unique(array_map(fn (Entry $entry): string => $entry->translation_group, $entries))));
    }

    public function sources(bool $whole): array
    {
        $text = ['price', ...($this->shop->showsNet() ? ['net_price'] : []), 'sku', 'stock'];

        return [
            ...array_map(fn (string $key): array => ['key' => "shop.{$key}", 'label' => (string) __("shop.sources.{$key}"), 'kind' => 'text'], $text),
            ...array_map(fn (string $key): array => ['key' => "shop.{$key}", 'label' => (string) __("shop.sources.{$key}"), 'kind' => 'module'], ['price_box', 'rating', ...($whole ? ['gallery', 'buy'] : [])]),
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
            'shop.rating' => $html($this->reviews->summary($entry->translation_group, link: $whole)),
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
        return ['html' => $this->markup->page($entry, $this->offers->of($entry), $this->reviews->summary($entry->translation_group, link: true)), 'fields' => [ProductMarkup::IMAGES, ProductMarkup::SUMMARY]];
    }

    public function cards(array $entries): string
    {
        $this->prepare($entries);

        return $this->markup->cards($entries, $this->offers->of(...), fn (Entry $entry): string => $this->reviews->summary($entry->translation_group, link: false));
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
            ...$this->ratingSchema($entry),
            'offers' => $single !== null
                ? ['@type' => 'Offer', 'price' => Price::decimal($single->gross), ...$about]
                : ['@type' => 'AggregateOffer', 'lowPrice' => Price::decimal($offer->lowest()), 'highPrice' => Price::decimal($offer->highest()), 'offerCount' => count($offer->variants), ...$about],
        ];
    }

    /** @return array<string, mixed> the average, and the newest reviews that say something */
    private function ratingSchema(Entry $entry): array
    {
        $rating = $this->ratings->of($entry->translation_group);

        if ($rating === null) {
            return [];
        }

        $reviews = Review::query()->where('product_group', $entry->translation_group)->where('status', Review::APPROVED)->whereNotNull('body')->orderByDesc('approved_at')->orderByDesc('id')->limit(5)->get();

        return [
            'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => $rating['average'], 'reviewCount' => $rating['count'], 'bestRating' => 5],
            ...($reviews->isEmpty() ? [] : ['review' => $reviews->map(fn (Review $review): array => [
                '@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $review->name], 'datePublished' => $review->created_at->format('Y-m-d'),
                'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $review->rating, 'bestRating' => 5], 'reviewBody' => $review->body,
            ])->values()->all()]),
        ];
    }

    public function api(Entry $entry): array
    {
        $offer = $this->offers->of($entry);

        return ['rating' => $this->ratings->of($entry->translation_group), 'product' => $offer === null ? null : [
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
