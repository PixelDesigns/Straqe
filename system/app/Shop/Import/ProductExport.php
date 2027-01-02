<?php

declare(strict_types=1);

namespace App\Shop\Import;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Http\SiteUrl;
use App\Core\Money\Price;
use App\Core\Settings\SiteTime;
use App\Core\System\Csv;
use App\Core\System\Value;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ProductMarkup;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The products as a CSV file in the format of WooCommerce's export, with
 * prices with VAT: what ProductImport reads back (M15.10).
 */
final readonly class ProductExport
{
    private const array HEADER = ['ID', 'Type', 'SKU', 'Name', 'Published', 'Short description', 'Description', 'Date sale price starts', 'Date sale price ends', 'Tax class', 'In stock?', 'Stock', 'Weight (kg)', 'Sale price', 'Regular price', 'Categories', 'Images', 'Parent'];

    public function __construct(private ShopSettings $shop, private Locales $locales, private MediaLibrary $media, private SiteTime $time) {}

    public function download(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [...self::HEADER, ...array_merge(...array_map(fn (int $n): array => ["Attribute {$n} name", "Attribute {$n} value(s)", "Attribute {$n} visible", "Attribute {$n} global"], range(1, ProductService::MAX_OPTIONS)))], ',', '"', '');
            $paths = $this->categoryPaths();

            Entry::query()->where('type', ProductService::TYPE)->where('locale', $this->locales->default())->orderBy('id')->chunkById(100, function ($entries) use ($out, $paths): void {
                $products = Product::query()->with('variants')->whereIn('translation_group', $entries->pluck('translation_group'))->get()->keyBy('translation_group');
                $terms = DB::table('entry_term')->whereIn('entry_id', $entries->modelKeys())->orderBy('sort_order')->get(['entry_id', 'term_id'])->groupBy('entry_id');
                $images = $this->media->summaries(array_values(array_unique(Value::strings([
                    ...$entries->flatMap(fn (Entry $entry): array => ReferenceField::ids($entry->fields[ProductMarkup::IMAGES] ?? null))->all(),
                    ...$products->flatMap(fn (Product $product) => $product->variants->pluck('media_id'))->filter()->all(),
                ]))));

                foreach ($entries as $entry) {
                    $product = $products->get($entry->translation_group);

                    if ($product !== null) {
                        $categories = array_values(array_filter(array_map(fn (string $term): string => $paths[$term] ?? '', Value::strings($terms->get($entry->id)?->pluck('term_id')->all()))));
                        $urls = array_values(array_map(fn (string $id): string => SiteUrl::to($images[$id]['url']), array_filter(ReferenceField::ids($entry->fields[ProductMarkup::IMAGES] ?? null), fn (string $id): bool => isset($images[$id]))));

                        foreach ($this->rows($entry, $product, $categories, $urls, $images) as $row) {
                            fputcsv($out, array_map(Csv::safe(...), $row), ',', '"', '');
                        }
                    }
                }
            });

            fclose($out);
        }, 'termekek-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  list<string>  $categories
     * @param  list<string>  $urls
     * @param  array<string, array{url: string}>  $images
     * @return list<list<string>>
     */
    private function rows(Entry $entry, Product $product, array $categories, array $urls, array $images): array
    {
        $locale = $this->locales->default();
        $rate = $this->shop->rate($product->vat);
        $currency = $this->shop->currency();
        $isVariable = ($product->options ?? []) !== [];
        $money = fn (?int $net): string => $net === null ? '' : Price::decimal(Price::gross($net, $rate, $currency));
        $date = fn (?\DateTimeInterface $at): string => $at === null ? '' : str_replace('T', ' ', $this->time->toInput($at)).':00';
        $kind = match ($product->kind) {
            'service' => ', virtual',
            'download' => ', downloadable, virtual',
            default => '',
        };
        $stock = fn (Variant $variant): array => [$variant->enabled && (! $product->track_stock || $variant->stock > 0) ? '1' : '0', $product->track_stock ? (string) $variant->stock : ''];
        $weight = fn (Variant $variant): string => $variant->weight === null ? '' : rtrim(rtrim(number_format($variant->weight / 1000, 3, '.', ''), '0'), '.');
        $options = $product->options ?? [];
        $names = [];

        foreach ($options as $option) {
            foreach ($option['values'] as $value) {
                $names[$value['id']] = Product::nameIn($value['name'], $locale, $locale);
            }
        }

        $attributes = function (?Variant $variant) use ($options, $locale, $names): array {
            $cells = [];

            foreach (range(0, ProductService::MAX_OPTIONS - 1) as $n) {
                $option = $options[$n] ?? null;
                $values = $option === null ? [] : ($variant === null
                    ? array_map(fn (array $value): string => Product::nameIn($value['name'], $locale, $locale), $option['values'])
                    : [$names[explode('-', $variant->choice)[$n] ?? ''] ?? '']);
                $cells = [...$cells, $option === null ? '' : Product::nameIn($option['name'], $locale, $locale), implode(', ', array_map(fn (string $value): string => str_replace(',', '\\,', $value), $values)), $option === null ? '' : '1', $option === null ? '' : '0'];
            }

            return $cells;
        };
        $first = $product->variants->first();
        $common = [$entry->status === EntryStatus::Published ? '1' : '0', Value::string($entry->fields[ProductMarkup::SUMMARY] ?? ''), Value::string($entry->fields['leiras'] ?? ''), $date($product->sale_from), $date($product->sale_until), $product->vat === $this->shop->rates()[0]['key'] ? '' : (string) $product->vat];

        if (! $isVariable && $first !== null) {
            return [[$entry->id, 'simple'.$kind, (string) $first->sku, $entry->title, ...$common, ...$stock($first), $weight($first), $money($first->sale_price), $money($first->net_price), implode(', ', $categories), implode(', ', $urls), '', ...$attributes(null)]];
        }

        $rows = [[$entry->id, 'variable'.$kind, '', $entry->title, ...$common, '1', '', '', '', '', implode(', ', $categories), implode(', ', $urls), '', ...$attributes(null)]];

        foreach ($product->variants as $variant) {
            $image = $variant->media_id !== null && isset($images[$variant->media_id]) ? SiteUrl::to($images[$variant->media_id]['url']) : '';
            $rows[] = [$variant->id, 'variation'.$kind, (string) $variant->sku, $entry->title, $variant->enabled ? '1' : '0', '', '', '', '', '', ...$stock($variant), $weight($variant), $money($variant->sale_price), $money($variant->net_price), '', $image, 'id:'.$entry->id, ...$attributes($variant)];
        }

        return $rows;
    }

    /** @return array<string, string> "Ruha > Póló" by term id */
    private function categoryPaths(): array
    {
        $terms = DB::table('terms')->where('taxonomy', 'product_category')->get(['id', 'parent_id', 'name'])->keyBy('id');
        $paths = [];

        foreach ($terms as $id => $term) {
            $names = [];

            for ($at = $term, $steps = 0; $at !== null && $steps < 10; $at = $terms->get(Value::string($at->parent_id)), $steps++) {
                array_unshift($names, Value::string($at->name));
            }

            $paths[(string) $id] = implode(' > ', $names);
        }

        return $paths;
    }
}
