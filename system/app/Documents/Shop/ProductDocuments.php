<?php

declare(strict_types=1);

namespace App\Documents\Shop;

use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Core\System\Value;
use App\Documents\Shop\Models\DocumentProduct;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use Illuminate\Support\Facades\DB;

/**
 * Which documents a product has: its own, those of its categories (and of
 * the ones above them) and those of its variants. A product can be left
 * out of what its category would give it. The one place that works it out.
 */
final readonly class ProductDocuments
{
    /**
     * By product (the group of its pages): the documents, each with the
     * variants it is about; an empty list is every variant.
     *
     * @param  list<string>  $products
     * @return array<string, array<string, list<string>>>
     */
    public function of(array $products): array
    {
        $products = array_values(array_unique($products));

        if ($products === []) {
            return [];
        }

        $variants = DB::table('shop_variants')->join('shop_products', 'shop_products.id', '=', 'shop_variants.product_id')->whereIn('shop_products.translation_group', $products)
            ->pluck('shop_products.translation_group', 'shop_variants.id')->all();
        $categories = $this->categories($products);
        $all = array_values(array_unique(array_merge(...array_values($categories))));
        $links = DocumentProduct::query()->where(function ($some) use ($products, $variants, $all): void {
            $some->where(fn ($q) => $q->where('target', DocumentProduct::PRODUCT)->whereIn('target_id', $products))
                ->orWhere(fn ($q) => $q->where('target', DocumentProduct::VARIANT)->whereIn('target_id', array_keys($variants)))
                ->orWhere(fn ($q) => $q->where('target', DocumentProduct::CATEGORY)->whereIn('target_id', $all));
        })->get();
        $found = array_fill_keys($products, []);

        foreach ($products as $product) {
            $out = $links->where('excluded', true)->where('target', DocumentProduct::PRODUCT)->where('target_id', $product)->pluck('document_id')->all();
            $only = [];

            foreach ($links->where('excluded', false) as $link) {
                if ($link->target === DocumentProduct::VARIANT) {
                    // One of its own counts whatever its category says.
                    ($variants[$link->target_id] ?? null) !== $product ?: $only[$link->document_id][] = $link->target_id;
                } elseif (! in_array($link->document_id, $out, true) && ($link->target === DocumentProduct::PRODUCT ? $link->target_id === $product : in_array($link->target_id, $categories[$product], true))) {
                    $found[$product][$link->document_id] = [];
                }
            }

            $found[$product] += $only;
        }

        return $found;
    }

    /**
     * What somebody who bought these gets.
     *
     * @param  list<string>  $variantIds
     * @return list<string>
     */
    public function ofVariants(array $variantIds): array
    {
        $variantIds = array_values(array_unique($variantIds));
        $products = $variantIds === [] ? [] : DB::table('shop_variants')->join('shop_products', 'shop_products.id', '=', 'shop_variants.product_id')->whereIn('shop_variants.id', $variantIds)->pluck('shop_products.translation_group')->all();
        /** @var list<string> $products */
        $ids = [];

        foreach ($this->of($products) as $documents) {
            foreach ($documents as $id => $only) {
                if ($only === [] || array_intersect($only, $variantIds) !== []) {
                    $ids[] = $id;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The variants a document is about: the other way round.
     *
     * @return list<string>
     */
    public function variantsOf(string $documentId): array
    {
        $links = DocumentProduct::query()->where('document_id', $documentId)->where('excluded', false)->get();
        $targets = fn (string $target): array => array_values($links->where('target', $target)->pluck('target_id')->all());
        $products = $targets(DocumentProduct::PRODUCT);

        if ($targets(DocumentProduct::CATEGORY) !== []) {
            // Every product with a category is asked: a category gives to those under it too.
            $products = [...$products, ...Entry::query()->where('type', ProductService::TYPE)->whereHas('terms', fn ($terms) => $terms->where('taxonomy', 'product_category'))->distinct()->pluck('translation_group')->all()];
        }

        /** @var list<string> $products */
        $having = [];

        foreach (array_chunk(array_values(array_unique($products)), 300) as $some) {
            foreach ($this->of($some) as $product => $documents) {
                ($documents[$documentId] ?? null) !== [] ?: $having[] = $product;
            }
        }

        return array_values(array_unique(Value::strings([...$targets(DocumentProduct::VARIANT), ...DB::table('shop_variants')->join('shop_products', 'shop_products.id', '=', 'shop_variants.product_id')->whereIn('shop_products.translation_group', $having)->pluck('shop_variants.id')->all()])));
    }

    /**
     * The categories of the products, with those above them, by the groups of their translations.
     *
     * @param  list<string>  $products
     * @return array<string, list<string>>
     */
    public function categories(array $products): array
    {
        $found = array_fill_keys($products, []);
        /** @var array<string, array{group: string, parent: string|null}> $terms */
        $terms = Term::query()->where('taxonomy', 'product_category')->get(['id', 'parent_id', 'translation_group'])->keyBy('id')->map(fn (Term $term): array => ['group' => $term->translation_group, 'parent' => $term->parent_id])->all();

        foreach (Entry::query()->where('type', ProductService::TYPE)->whereIn('translation_group', $products)->with('terms')->get() as $entry) {
            foreach ($entry->terms->where('taxonomy', 'product_category') as $term) {
                for ($id = $term->id, $depth = 0; $id !== null && isset($terms[$id]) && $depth < 10; $id = $terms[$id]['parent'], $depth++) {
                    $found[$entry->translation_group][] = $terms[$id]['group'];
                }
            }
        }

        return array_map(fn (array $groups): array => array_values(array_unique($groups)), $found);
    }

    /**
     * The names of variants, as the product's page writes them.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function variantNames(array $ids, string $locale, string $default): array
    {
        $names = [];

        foreach (Variant::query()->with('product')->whereKey($ids)->get() as $variant) {
            $chosen = explode('-', $variant->choice);
            $parts = [];

            foreach ($variant->product->options ?? [] as $option) {
                foreach ($option['values'] as $value) {
                    if (in_array($value['id'], $chosen, true)) {
                        $parts[] = $variant->product::nameIn($value['name'], $locale, $default);
                    }
                }
            }

            $names[$variant->id] = $parts === [] ? (string) $variant->sku : implode(' / ', $parts);
        }

        return $names;
    }
}
