<?php

declare(strict_types=1);

namespace App\Shop\Products;

use App\Content\Entries\EntryIndexer;
use App\Content\Events\PublicContentChanged;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Extensions\ShopExtensions;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\Reviews\ReviewService;
use App\Shop\ShopSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Every change of a product's price, stock and variants goes through here. */
final readonly class ProductService
{
    public const string TYPE = 'product';

    public const int MAX_OPTIONS = 3;

    public const int MAX_VALUES = 30;

    public const int MAX_VARIANTS = 100;

    public function __construct(
        private ShopSettings $shop,
        private ActivityLogger $log,
        private SchemaRepository $schema,
        private EntryIndexer $indexer,
        private Locales $locales,
        private ShopExtensions $extensions,
    ) {}

    public static function of(Entry $entry): ?Product
    {
        return Product::query()->with('variants')->where('translation_group', $entry->translation_group)->first();
    }

    /**
     * Already checked by ProductRequest.
     *
     * @param  array{kind: string, vat: string, track_stock: bool, no_withdrawal?: bool, options: list<array{id: string, name: string, look?: string, values: list<array{id: string, name: string, color?: string|null, image?: string|null}>}>, variants: list<array{id: string|null, values: list<string>, sku: string|null, price: string|null, stock: int, stock_before: int, weight: int|null, media: string|null, enabled: bool, sale_price?: string|null, price_key?: string|null}>, sale_from?: CarbonImmutable|null, sale_until?: CarbonImmutable|null, downloads?: list<string>, download_days?: int|null, download_count?: int|null, fields?: list<array{id: string, type: string, required: bool, label: string}>}  $input
     */
    public function save(Entry $entry, array $input, User $user): void
    {
        DB::transaction(function () use ($entry, $input, $user): void {
            Product::query()->insertOrIgnore([
                'id' => (new Product)->newUniqueId(), 'translation_group' => $entry->translation_group, 'created_at' => now(), 'updated_at' => now(),
            ]);
            // Locked: an order takes from the stock at the same time.
            $product = Product::query()->where('translation_group', $entry->translation_group)->lockForUpdate()->firstOrFail();
            $product->kind = $input['kind'];
            $product->vat = $input['vat'];
            $product->track_stock = $input['track_stock'];
            $product->no_withdrawal = $input['no_withdrawal'] ?? false;
            $product->options = $this->options($product, $input['options'], $entry->locale);
            $product->downloads = $input['kind'] === 'download' && ($input['downloads'] ?? []) !== [] ? array_map(fn (string $media): array => ['media' => $media], $input['downloads']) : null;
            $product->download_days = $input['download_days'] ?? null;
            $product->download_count = $input['download_count'] ?? null;
            $product->fields = $this->fields($product, $input['fields'] ?? [], $entry->locale);
            $product->sale_from = $input['sale_from'] ?? null;
            $product->sale_until = $input['sale_until'] ?? null;
            $product->save();

            $existing = $product->variants()->lockForUpdate()->get()->keyBy('id');
            $kept = array_filter(array_column($input['variants'], 'id'));
            Variant::query()->where('product_id', $product->id)->whereKeyNot($kept)->delete();
            // Two that change places would meet for a moment on the unique keys.
            Variant::query()->where('product_id', $product->id)->update(['choice' => DB::raw('id'), 'sku' => null]);

            foreach ($input['variants'] as $position => $row) {
                $variant = $existing[$row['id'] ?? ''] ?? new Variant;
                $isNew = ! $variant->exists;
                $price = $row['price'] === null ? null : Price::parse($row['price']);
                // One that follows the price list: the list says it, whatever was typed. An import does not tell of it.
                $key = array_key_exists('price_key', $row) ? $row['price_key'] : $variant->price_key;
                $listed = $key === null ? null : $this->extensions->priceOf($key);

                if ($listed !== null) {
                    $price = Price::net($listed, $this->shop->rate($product->vat));
                }
                // The difference, not the number: what was sold since the editor opened stays sold.
                $stock = $isNew ? $row['stock'] : max(0, $variant->stock + $row['stock'] - $row['stock_before']);

                $values = [
                    'product_id' => $product->id,
                    'choice' => implode('-', $row['values']),
                    'sku' => $row['sku'],
                    'net_price' => $price,
                    // With the list switched off it is kept: switched on again it leads on.
                    'price_key' => $listed !== null || ! $this->extensions->hasPrices() ? $key : null,
                    'sale_price' => ($row['sale_price'] ?? null) === null ? null : Price::parse((string) $row['sale_price']),
                    'stock' => $stock,
                    'weight' => $row['weight'],
                    'media_id' => $row['media'],
                    'enabled' => $row['enabled'],
                    'position' => $position,
                ];

                if ($isNew) {
                    $variant->forceFill($values)->save();
                } else {
                    // Not save(): the model does not know that its choice and number were set aside.
                    Variant::query()->whereKey($variant->id)->update([...$values, 'updated_at' => now()]);
                }

            }

            $this->sale($product->refresh());
            $this->index($product);
            $this->log->log('product.updated', $entry, ['name' => $entry->title], $user);
            $this->syncMedia($entry);
        });

        event(new PublicContentChanged);
    }

    /**
     * The images of an import (M15.10), beside the rest of the variants.
     *
     * @param  array<string, string>  $images  media id by variant id
     */
    public function setVariantImages(Entry $entry, array $images): void
    {
        $product = self::of($entry);

        foreach ($product === null ? [] : $product->variants as $variant) {
            if (isset($images[$variant->id])) {
                Variant::query()->whereKey($variant->id)->update(['media_id' => $images[$variant->id]]);
            }
        }

        $this->syncMedia($entry);
        event(new PublicContentChanged);
    }

    /** The copy of a product: the same prices and choices, but no item numbers and nothing in stock. */
    public function duplicate(Entry $source, Entry $copy): void
    {
        $product = self::of($source);

        if ($product === null) {
            return;
        }

        $new = $product->replicate(['translation_group']);
        $new->translation_group = $copy->translation_group;
        $new->save();

        foreach ($product->variants as $variant) {
            $other = $variant->replicate(['sku', 'stock']);
            $other->forceFill(['product_id' => $new->id, 'sku' => null, 'stock' => 0])->save();

        }

        $this->sale($new->refresh());
        $this->index($new);
    }

    /** The name of a product by the group of its pages, in the site's own language when it has a page in it. */
    public static function titleOf(string $group): ?string
    {
        $titles = Entry::query()->where('type', self::TYPE)->where('translation_group', $group)->pluck('title', 'locale');

        return Value::text($titles->get(app(Locales::class)->default()) ?? $titles->first());
    }

    /** With the last language version the product goes as well. */
    public function forget(Entry $entry): void
    {
        if (! Entry::query()->where('translation_group', $entry->translation_group)->exists()) {
            Product::query()->where('translation_group', $entry->translation_group)->delete();
            app(ReviewService::class)->forgetProduct($entry->translation_group);
        }
    }

    /**
     * Sales that begin or end now, by their time window (every minute).
     *
     * @return int how many changed
     */
    public function turnSales(): int
    {
        $now = now();
        $starting = Product::query()->whereNull('sale_started_at')
            ->where(fn ($query) => $query->whereNull('sale_from')->orWhere('sale_from', '<=', $now))
            ->where(fn ($query) => $query->whereNull('sale_until')->orWhere('sale_until', '>', $now))
            ->whereHas('variants', fn ($query) => $query->whereColumn('sale_price', '<', 'net_price'))
            ->pluck('id');
        $ending = Product::query()->whereNotNull('sale_started_at')
            ->where(fn ($query) => $query->where('sale_until', '<=', $now)->orWhere('sale_from', '>', $now))
            ->pluck('id');

        foreach ([...$starting, ...$ending] as $id) {
            DB::transaction(function () use ($id): void {
                $product = Product::query()->lockForUpdate()->findOrFail(Value::string($id));
                $this->sale($product);
                $this->index($product);
            });
        }

        if ($starting->isNotEmpty() || $ending->isNotEmpty()) {
            event(new PublicContentChanged);
        }

        return $starting->count() + $ending->count();
    }

    /** @return list<string> the pictures of the variants and of the swatches */
    public static function pictures(?Product $product): array
    {
        $ids = $product === null ? [] : [...$product->variants->pluck('media_id')->all(), ...array_merge(...array_map(fn (array $option): array => array_column($option['values'], 'image'), $product->options ?? []))];

        return array_values(array_unique(array_filter($ids, is_string(...))));
    }

    /** The names of the options in another set of languages. */
    public function indexAll(): void
    {
        Product::query()->chunkById(200, fn ($products) => $products->each($this->index(...)));
    }

    /** The variants that take their price from a list, once it changed. One whose price is gone keeps the last, as its own. */
    public function followPrices(): void
    {
        $ids = $this->extensions->hasPrices() ? Variant::query()->whereNotNull('price_key')->distinct()->pluck('product_id') : collect();

        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $product = Product::query()->lockForUpdate()->findOrFail(Value::string($id));

                foreach ($product->variants()->whereNotNull('price_key')->lockForUpdate()->get() as $variant) {
                    $gross = $this->extensions->priceOf((string) $variant->price_key);
                    Variant::query()->whereKey($variant->id)->update($gross === null ? ['price_key' => null] : ['net_price' => Price::net($gross, $this->shop->rate($product->vat)), 'updated_at' => now()]);
                }

                $this->sale($product);
                $this->index($product);
            });
        }

        if ($ids->isNotEmpty()) {
            event(new PublicContentChanged);
        }
    }

    /** Another VAT rate or currency is another price for the customer: noted for all. */
    public function repriceAll(): void
    {
        // What the customer pays stays for these, the net price behind it moves.
        $this->followPrices();
        $this->indexAll();
        Variant::query()->whereNotNull('net_price')->with('product:id,vat')->select(['id', 'product_id', 'net_price'])->chunkById(500, function ($variants): void {
            DB::table('shop_price_history')->insert($variants->map(
                fn (Variant $variant): array => $this->historyRow($variant->id, (int) $variant->net_price, $this->shop->rate($variant->product->vat)),
            )->all());
        });
    }

    /** What the public lists filter and sort by (ProductFilter). */
    private function index(Product $product): void
    {
        $rate = $this->shop->rate($product->vat);
        $currency = $this->shop->currency();
        $default = $this->locales->default();
        $names = [];

        foreach ($product->options ?? [] as $option) {
            foreach ($option['values'] as $position => $value) {
                $names[$value['id']] = ['option' => $option['name'], 'value' => $value['name'], 'position' => $position];
            }
        }

        $variants = $product->variants()->get();
        $rows = [];

        foreach ($variants as $variant) {
            $variant->setRelation('product', $product);
            $gross = $variant->currentNet() === null ? null : Price::gross((int) $variant->currentNet(), $rate, $currency);

            if ($gross !== $variant->gross_price) {
                Variant::query()->whereKey($variant->id)->update(['gross_price' => $gross]);
            }

            foreach ($variant->choice === '' ? [] : explode('-', $variant->choice) as $value) {
                foreach (isset($names[$value]) ? $this->locales->all() : [] as $locale) {
                    $option = Product::nameIn($names[$value]['option'], $locale, $default);
                    $name = Product::nameIn($names[$value]['value'], $locale, $default);
                    $slug = self::slug($option);

                    // Two options of one name would be one in the filter: the first counts.
                    $rows["{$variant->id}|{$locale}|{$slug}"] ??= [
                        'variant_id' => $variant->id, 'locale' => $locale, 'option_slug' => $slug, 'option_name' => $option,
                        'value_slug' => self::slug($name), 'value_name' => $name, 'position' => $names[$value]['position'],
                    ];
                }
            }
        }

        DB::table('shop_variant_choices')->whereIn('variant_id', $variants->modelKeys())->delete();

        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DB::table('shop_variant_choices')->insert($chunk);
        }
    }

    /** In an address; a name without a letter ("★") still gets one. */
    private static function slug(string $name): string
    {
        return mb_substr(Str::slug($name), 0, 60) ?: substr(md5($name), 0, 8);
    }

    /**
     * Begins or ends the sale, and notes the prices that changed for the
     * customer: the lowest of the 30 days before a sale is taken from these.
     */
    private function sale(Product $product): void
    {
        $variants = $product->variants()->get()->each(fn (Variant $variant) => $variant->setRelation('product', $product));
        $isOn = $product->isSaleTime() && $variants->contains(fn (Variant $variant): bool => $variant->hasSalePrice());
        $rate = $this->shop->rate($product->vat);
        $currency = $this->shop->currency();

        if ($isOn && $product->sale_started_at === null) {
            $product->forceFill(['sale_started_at' => now()])->save();
        } elseif (! $isOn && $product->sale_started_at !== null) {
            $product->forceFill(['sale_started_at' => null])->save();
        }

        $last = DB::table('shop_price_history')->whereIn('id', DB::table('shop_price_history')->whereIn('variant_id', $variants->modelKeys())->groupBy('variant_id')->selectRaw('max(id)'))
            ->get(['variant_id', 'gross_price', 'currency'])->keyBy('variant_id');

        foreach ($variants as $variant) {
            // Before the new price is noted: the 30 days before the sale, without it.
            $reference = $variant->isOnSale() ? ($variant->sale_reference ?? $this->lowest($variant->id, $currency)) : null;

            if ($reference !== $variant->sale_reference) {
                Variant::query()->whereKey($variant->id)->update(['sale_reference' => $reference]);
            }

            $net = $variant->currentNet();
            $before = $last->get($variant->id);

            if ($net !== null && ($before === null || $before->currency !== $currency || Value::int($before->gross_price) !== Price::gross($net, $rate, $currency))) {
                DB::table('shop_price_history')->insert($this->historyRow($variant->id, $net, $rate));
            }
        }
    }

    /** The lowest gross price of the last 30 days, with the one that was on at their beginning. */
    private function lowest(string $variantId, string $currency): ?int
    {
        $since = now()->subDays(30);
        $history = DB::table('shop_price_history')->where('variant_id', $variantId)->where('currency', $currency);
        $at = (clone $history)->where('created_at', '<', $since)->orderByDesc('id')->value('gross_price');
        $within = (clone $history)->where('created_at', '>=', $since)->min('gross_price');
        $prices = array_filter([$at, $within], fn (mixed $price): bool => $price !== null);

        return $prices === [] ? null : Value::int(min($prices));
    }

    /** @return array<string, mixed> */
    private function historyRow(string $variantId, int $net, int $rate): array
    {
        $currency = $this->shop->currency();

        return ['variant_id' => $variantId, 'net_price' => $net, 'gross_price' => Price::gross($net, $rate, $currency), 'currency' => $currency, 'created_at' => now()];
    }

    /**
     * The names in the entry's language beside those of the others.
     *
     * @param  list<array{id: string, name: string, look?: string, values: list<array{id: string, name: string, color?: string|null, image?: string|null}>}>  $options
     * @return list<array{id: string, name: array<string, string>, look: string, values: list<array{id: string, name: array<string, string>, color: string|null, image: string|null}>}>|null
     */
    private function options(Product $product, array $options, string $locale): ?array
    {
        $known = [];

        foreach ($product->options ?? [] as $option) {
            $known[$option['id']] = $option['name'];

            foreach ($option['values'] as $value) {
                $known["{$option['id']}.{$value['id']}"] = $value['name'];
            }
        }

        $result = array_map(fn (array $option): array => [
            'id' => $option['id'],
            'name' => [...$known[$option['id']] ?? [], $locale => $option['name']],
            'look' => $option['look'] ?? 'list',
            'values' => array_map(fn (array $value): array => [
                'id' => $value['id'],
                'name' => [...$known["{$option['id']}.{$value['id']}"] ?? [], $locale => $value['name']],
                'color' => $value['color'] ?? null,
                'image' => $value['image'] ?? null,
            ], $option['values']),
        ], $options);

        return $result === [] ? null : $result;
    }

    /**
     * @param  list<array{id: string, type: string, required: bool, label: string}>  $fields
     * @return list<array{id: string, type: string, required: bool, label: array<string, string>}>|null
     */
    private function fields(Product $product, array $fields, string $locale): ?array
    {
        $known = array_column($product->fields ?? [], 'label', 'id');
        $result = array_map(fn (array $field): array => [...$field, 'label' => [...$known[$field['id']] ?? [], $locale => $field['label']]], $fields);

        return $result === [] ? null : $result;
    }

    /** The pictures of the variants count as used, in every language version. */
    private function syncMedia(Entry $entry): void
    {
        $type = $this->schema->get()->type($entry->type);

        if ($type !== null) {
            foreach (Entry::query()->where('translation_group', $entry->translation_group)->get() as $version) {
                $this->indexer->syncMedia($version, $type);
            }
        }
    }
}
