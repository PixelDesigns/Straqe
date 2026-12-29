<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Shop\Cart\CartService;
use App\Shop\ShopSettings;

/**
 * The HTML of a product: the same pieces in the builder's elements and in
 * the built-in look. Without its script (data-cms-product in
 * rendering/partials/element-scripts) everything is there, a picture is a
 * link and the variants are one list.
 */
final readonly class ProductMarkup
{
    /** Keys of the product's fields (Definitions/content-types/product.json). */
    public const string IMAGES = 'kepek';

    public const string SUMMARY = 'rovid_leiras';

    public function __construct(private ShopSettings $shop, private MediaLibrary $media, private PublicUrls $urls, private WithdrawalPage $withdrawal) {}

    public function price(Offer $offer): string
    {
        $net = $this->shop->showsNet() ? '<span class="b-product-net" data-cms-net="'.$offer->productId.'">'.$this->net($offer->netPrice()).'</span>' : '';

        // On sale: the lowest price of the 30 days before it (Fgytv. 2/A. §); the variant's, when it is chosen.
        $was = $offer->lowest() === $offer->highest() ? $this->first($offer)->was : null;
        $onSale = array_any($offer->variants, fn (OfferVariant $variant): bool => $variant->was !== null);
        $before = $onSale ? '<span class="b-product-was" data-cms-was="'.$offer->productId.'"'.($was === null ? ' hidden' : '').'>'.e(__('shop_public.sale.was')).' <s>'.($was === null ? '' : e($offer->format($was))).'</s></span>' : '';

        return '<span class="b-product-amount" data-cms-price="'.$offer->productId.'">'.e($offer->price()).'</span>'.$before.$net;
    }

    /** "Raktáron", "Már csak 2 db", "Elfogyott". */
    public function stock(OfferVariant $variant): string
    {
        return match (true) {
            ! $variant->isAvailable() => (string) __('shop_public.out'),
            $variant->stock !== null && $variant->stock <= $this->shop->lowStock() => (string) __('shop_public.low', ['count' => $variant->stock]),
            default => (string) __('shop_public.in'),
        };
    }

    public function buy(Offer $offer): string
    {
        $first = $this->first($offer);
        $pictures = $this->media->pictures(array_values(array_unique(array_filter([...array_map(fn (OfferVariant $variant): ?string => $variant->media, $offer->variants), ...array_merge(...array_map(fn (array $look): array => array_column($look['values'], 'image'), $offer->looks))]))), $offer->locale);
        $html = '<input type="hidden" name="variant" value="'.$first->id.'">';
        $data = '';

        if ($offer->options !== []) {
            $data = " data-options='".self::json($offer->options)."' data-variants='".self::json(array_map(fn (OfferVariant $variant): array => [
                'id' => $variant->id,
                'values' => $variant->values,
                'price' => $offer->format($variant->gross),
                'was' => $variant->was === null ? '' : $offer->format($variant->was),
                'net' => $this->shop->showsNet() ? $this->net($offer->format($variant->net)) : '',
                'stock' => $this->stock($variant),
                'state' => $this->state($variant),
                'image' => $variant->media === null ? null : $pictures[$variant->media] ?? null,
            ], $offer->variants))."'".($offer->looks === [] ? '' : " data-looks='".self::json((object) array_map(fn (array $look): array => ['look' => $look['look'], 'values' => array_map(fn (array $value): array => [
                'color' => $value['color'],
                'image' => $value['image'] === null ? null : $pictures[$value['image']] ?? null,
            ], $look['values'])], $offer->looks))."'");
            $choices = implode('', array_map(fn (OfferVariant $variant): string => '<option value="'.$variant->id.'"'.($variant === $first ? ' selected' : '').($variant->isAvailable() ? '' : ' disabled').'>'
                .e($variant->name().' – '.$offer->format($variant->gross).($variant->isAvailable() ? '' : ' ('.__('shop_public.out').')')).'</option>', $offer->variants));
            $html = '<label class="b-product-choice"><span>'.e(__('shop_public.choose')).'</span><select class="b-product-select" name="variant">'.$choices.'</select></label>';
        }

        // What the customer gives for a product made to order.
        foreach ($offer->fields as $field) {
            $name = $field['type'] === 'file' ? "custom_files[{$field['id']}]" : "custom[{$field['id']}]";
            $required = $field['required'] ? ' required' : '';
            $input = match ($field['type']) {
                'textarea' => '<textarea name="'.$name.'" rows="3" maxlength="2000"'.$required.'></textarea>',
                'file' => '<input type="file" name="'.$name.'" accept=".jpg,.jpeg,.png,.webp,.pdf"'.$required.'>',
                default => '<input type="text" name="'.$name.'" maxlength="200"'.$required.'>',
            };
            $html .= '<label class="b-product-field"><span>'.e($field['label']).($field['required'] ? '' : ' ('.e(__('shop_public.checkout.optional')).')').'</span>'.$input.'</label>';
        }

        $files = array_any($offer->fields, fn (array $field): bool => $field['type'] === 'file') ? ' enctype="multipart/form-data"' : '';

        // A plain form to the cart: the page is stored, so it holds nothing of the visitor.
        return '<form class="b-product-form" action="'.e($this->urls->to('/'.ShopPages::CART, $offer->locale)).'" method="post"'.$files.' data-cms-product="'.$offer->productId.'"'.$data.'>'.$html
            .'<p class="b-product-stock" role="status" data-state="'.$this->state($first).'">'.e($this->stock($first)).'</p>'
            .'<div class="b-product-add"><label><span>'.e(__('shop_public.cart.quantity')).'</span><input type="number" name="quantity" value="1" min="1" max="'.CartService::MAX_QUANTITY.'"></label>'
            .'<button class="b-product-button" type="submit"'.($offer->isAvailable() ? '' : ' disabled').'>'.e(__('shop_public.add')).'</button></div></form>';
    }

    public function gallery(Entry $entry): string
    {
        $ids = ReferenceField::ids($entry->fields[self::IMAGES] ?? null);
        $found = $this->media->pictures($ids, $entry->locale);
        $pictures = array_values(array_filter(array_map(fn (string $id): ?array => $found[$id] ?? null, $ids)));

        if ($pictures === []) {
            return '';
        }

        $html = '<div class="b-product-main"><a href="'.e($pictures[0]['url']).'">'.$this->image($pictures[0], $entry->title, '(min-width: 768px) 50vw, 100vw', lazy: false).'</a></div>';

        if (count($pictures) > 1) {
            $html .= '<ul class="b-product-thumbs">'.implode('', array_map(fn (array $picture, int $index): string => '<li><a href="'.e($picture['url']).'"'.($index === 0 ? ' aria-current="true"' : '').'>'
                // Each small picture with a name of its own: "Blue shirt – 2 / 6", not the same link six times.
                .$this->image($picture, $entry->title.' – '.($index + 1).' / '.count($pictures), '6rem', lazy: true).'</a></li>', $pictures, array_keys($pictures))).'</ul>';
        }

        return '<div class="b-product-pictures" data-cms-gallery="'.$entry->translation_group.'">'.$html.'</div>';
    }

    /**
     * @param  list<Entry>  $entries
     * @param  callable(Entry): (Offer|null)  $offers
     * @param  callable(Entry): string  $rating
     */
    public function cards(array $entries, callable $offers, callable $rating): string
    {
        $first = fn (Entry $entry): ?string => ReferenceField::ids($entry->fields[self::IMAGES] ?? null)[0] ?? null;
        $html = '';

        foreach ($entries as $entry) {
            $pictures ??= $this->media->pictures(array_values(array_unique(array_filter(array_map($first, $entries)))), $entry->locale);
            $picture = $pictures[$first($entry) ?? ''] ?? null;
            $offer = $offers($entry);

            $html .= '<li class="b-product-card"><a href="'.e((string) $this->urls->entry($entry)).'"><span class="b-product-card-image">'
                .($picture === null ? '' : $this->image($picture, '', '(min-width: 1024px) 25vw, 50vw', lazy: true)).'</span><span class="b-product-card-title">'.e($entry->title).'</span></a>'
                .$rating($entry).($offer === null ? '' : '<span class="b-product-card-price">'.e($offer->price()).'</span>')
                .($offer === null || $offer->isAvailable() ? '' : '<span class="b-product-stock" data-state="out">'.e(__('shop_public.out')).'</span>').'</li>';
        }

        return $html === '' ? '' : '<style>'.self::css().'</style><ul class="b-product-cards">'.$html.'</ul>';
    }

    /** The whole top of a product's page without a template. */
    public function page(Entry $entry, ?Offer $offer, string $rating): string
    {
        $summary = $entry->fields[self::SUMMARY] ?? null;
        $gallery = $this->gallery($entry);

        return '<style>'.self::css().'</style><div class="b-product-page"'.($gallery === '' ? ' data-plain' : '').'>'.$gallery.'<div class="b-product-info"><h1>'.e($entry->title).'</h1>'.$rating
            .($offer === null ? '' : '<p class="b-product-price">'.$this->price($offer).'</p>')
            .(is_string($summary) && $summary !== '' ? '<p>'.nl2br(e($summary)).'</p>' : '')
            .($offer === null ? '' : $this->buy($offer).'<p class="b-product-withdrawal">'.$this->withdrawal->link().'</p>').'</div></div>';
    }

    /** The CSS of the builder's elements, and what only the built-in look needs. */
    public static function css(): string
    {
        $css = '';

        foreach (['product-price', 'product-gallery', 'product-buy', 'product-filter', 'product-rating'] as $element) {
            $css .= trim((string) file_get_contents(resource_path("builder/elements/{$element}/style.css")));
        }

        return $css.trim((string) file_get_contents(resource_path('shop/default.css')));
    }

    /** The first that can be had; that is picked when the page opens. */
    private function first(Offer $offer): OfferVariant
    {
        return array_find($offer->variants, fn (OfferVariant $variant): bool => $variant->isAvailable()) ?? $offer->variants[0];
    }

    private function state(OfferVariant $variant): string
    {
        return match (true) {
            ! $variant->isAvailable() => 'out',
            $variant->stock !== null && $variant->stock <= $this->shop->lowStock() => 'low',
            default => 'in',
        };
    }

    private function net(string $amount): string
    {
        return e(__('shop_public.net', ['price' => $amount]));
    }

    /** @param array{url: string, alt: string, width: int|null, height: int|null, srcset: string} $picture */
    private function image(array $picture, string $alt, string $sizes, bool $lazy): string
    {
        return '<img src="'.e($picture['url']).'"'.($picture['srcset'] === '' ? '' : ' srcset="'.e($picture['srcset']).'" sizes="'.e($sizes).'"')
            .' alt="'.e($picture['alt'] !== '' ? $picture['alt'] : $alt).'"'.($picture['width'] === null ? '' : " width=\"{$picture['width']}\" height=\"{$picture['height']}\"")
            .($lazy ? ' loading="lazy"' : '').' decoding="async">';
    }

    /** For a single-quoted attribute. */
    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG);
    }
}
