<?php

declare(strict_types=1);

namespace App\Shop\Import;

use App\Content\Entries\EntryInput;
use App\Content\Entries\EntryService;
use App\Content\Fields\FieldSet;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Content\Terms\TermService;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ProductMarkup;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Products from a CSV file (WooCommerce's export, or ours): by item
 * number an existing product is changed, else a new one is made. In the
 * queue, a piece at a time; the images come after, by product.
 */
final readonly class ProductImport
{
    public const string FOLDER = 'shop-imports';

    public const int MAX_BYTES = 10 * 1024 * 1024;

    public const int MAX_IMAGES = 10;

    /** Seconds of one run in the queue: the rest goes on in the next. */
    private const int BUDGET = 25;

    public function __construct(
        private EntryService $entries,
        private ProductService $products,
        private TermService $terms,
        private SchemaRepository $schema,
        private FieldSet $fieldSet,
        private ShopSettings $shop,
        private Locales $locales,
        private SiteTime $time,
    ) {}

    /** The file is checked and kept; the import begins in the queue. */
    public function start(UploadedFile $file, bool $gross, User $user): ShopImport|string
    {
        $text = (string) file_get_contents($file->getRealPath());
        $read = ProductCsv::read($text);

        if ($read === null) {
            return (string) __('shop.import.not_csv');
        }

        ['groups' => $groups] = self::groups($read['rows'], $read['lines']);

        if ($groups === []) {
            return (string) __('shop.import.empty');
        }

        $import = new ShopImport;
        $import->forceFill(['user_id' => $user->id, 'name' => mb_substr($file->getClientOriginalName(), 0, 255), 'path' => '', 'gross' => $gross, 'total' => count($groups)])->save();
        $import->forceFill(['path' => self::FOLDER."/{$import->id}.csv"])->save();
        Storage::disk('local')->put($import->path, $text);
        RunImport::dispatch($import->id);

        return $import;
    }

    /** Old imports, with the file of one that stopped. */
    public static function purge(): int
    {
        $old = ShopImport::query()->where('created_at', '<', now()->subDays(30))->get();
        $old->each(fn (ShopImport $import) => Storage::disk('local')->delete($import->path));

        return Value::int(ShopImport::query()->whereKey($old->modelKeys())->delete());
    }

    /** One piece of it; the next is put in the queue. */
    public function run(ShopImport $import): void
    {
        $user = User::query()->find($import->user_id);
        $text = Storage::disk('local')->get($import->path);
        $read = $text === null ? null : ProductCsv::read($text);

        if ($user === null || $read === null) {
            $import->forceFill(['status' => 'failed'])->save();

            return;
        }

        ['groups' => $groups, 'problems' => $problems] = self::groups($read['rows'], $read['lines']);
        $import->forceFill(['status' => 'running', 'problems' => $import->done === 0 ? $problems : $import->problems])->save();
        $began = microtime(true);

        while ($import->done < count($groups) && microtime(true) - $began < self::BUDGET) {
            $group = $groups[$import->done];

            try {
                $result = $this->product($group, $import, $user);
            } catch (Throwable $exception) {
                report($exception);
                $result = (string) __('shop.import.failed_row');
            }

            $import->done++;

            if ($result === 'created') {
                $import->created++;
            } elseif ($result === 'updated') {
                $import->updated++;
            } else {
                $import->problems = [...$import->problems ?? [], (string) __('shop.import.line', ['line' => $group['line'], 'text' => $result])];
            }

            $import->save();
        }

        if ($import->done < count($groups)) {
            RunImport::dispatch($import->id);
        } else {
            $import->forceFill(['status' => 'done'])->save();
            Storage::disk('local')->delete($import->path);
        }
    }

    /**
     * The images of a product, already downloaded: the product's in its
     * field, the variants' beside them.
     *
     * @param  list<string>  $images  media ids
     * @param  array<string, string>  $variants  media id by variant id
     */
    public function attachImages(string $entryId, array $images, array $variants, User $user): void
    {
        $entry = Entry::query()->find($entryId);

        if ($entry === null) {
            return;
        }

        if ($images !== []) {
            $type = $this->type();
            $this->entries->update($entry, new EntryInput(
                title: $entry->title,
                slug: $entry->slug,
                fields: $this->fieldSet->normalize($type->fields, [...$entry->fields ?? [], ProductMarkup::IMAGES => $images], $entry->fields ?? [], true),
                terms: $this->currentTerms($entry, $type),
                status: $entry->status,
                publishedAt: $entry->published_at === null ? null : $entry->published_at->toImmutable(),
            ), $user);
        }

        if ($variants !== []) {
            $this->products->setVariantImages($entry, $variants);
        }
    }

    /**
     * The products of the rows: each with its variations.
     *
     * @param  list<array<string, string>>  $rows
     * @param  list<int>  $lines
     * @return array{groups: list<array{line: int, row: array<string, string>, variations: list<array<string, string>>}>, problems: list<string>}
     */
    public static function groups(array $rows, array $lines): array
    {
        $groups = [];
        $byId = [];
        $bySku = [];
        $problems = [];

        foreach ($rows as $index => $row) {
            $type = mb_strtolower($row['type'] ?? '');

            if (str_contains($type, 'variation')) {
                continue;
            }

            if (str_contains($type, 'grouped') || str_contains($type, 'external')) {
                $problems[] = (string) __('shop.import.line', ['line' => $lines[$index], 'text' => __('shop.import.skipped_type', ['type' => $row['type'] ?? ''])]);

                continue;
            }

            if (($row['name'] ?? '') === '') {
                $problems[] = (string) __('shop.import.line', ['line' => $lines[$index], 'text' => __('shop.import.no_name')]);

                continue;
            }

            $groups[] = ['line' => $lines[$index], 'row' => $row, 'variations' => []];
            $at = count($groups) - 1;

            if (($row['id'] ?? '') !== '') {
                $byId[$row['id']] = $at;
            }

            if (($row['sku'] ?? '') !== '') {
                $bySku[mb_strtolower($row['sku'])] = $at;
            }
        }

        foreach ($rows as $index => $row) {
            if (! str_contains(mb_strtolower($row['type'] ?? ''), 'variation')) {
                continue;
            }

            $parent = $row['parent'] ?? '';
            $at = str_starts_with($parent, 'id:') ? $byId[substr($parent, 3)] ?? null : $bySku[mb_strtolower($parent)] ?? null;

            if ($at === null) {
                $problems[] = (string) __('shop.import.line', ['line' => $lines[$index], 'text' => __('shop.import.no_parent', ['parent' => $parent])]);
            } else {
                $groups[$at]['variations'][] = [...$row, '_line' => (string) $lines[$index]];
            }
        }

        /** @var list<array{line: int, row: array<string, string>, variations: list<array<string, string>>}> $groups */
        return ['groups' => $groups, 'problems' => $problems];
    }

    /**
     * @param  array{line: int, row: array<string, string>, variations: list<array<string, string>>}  $group
     * @return string "created", "updated", or why it was left out
     */
    private function product(array $group, ShopImport $import, User $user): string
    {
        $row = $group['row'];
        $type = $this->type();
        $notes = [];
        $wooType = mb_strtolower($row['type'] ?? 'simple');
        $isVariable = str_contains($wooType, 'variable');
        $kind = str_contains($wooType, 'virtual') || str_contains($wooType, 'downloadable') ? 'service' : 'physical';
        $vat = $this->vat($row['tax_class'] ?? '');
        $rate = $this->shop->rate($vat);
        $rows = $isVariable ? $group['variations'] : [$row];

        if ($rows === []) {
            return (string) __('shop.import.no_variations');
        }

        $skus = array_values(array_filter(array_map(fn (array $item): string => $item['sku'] ?? '', [$row, ...$rows])));
        $entry = $this->find($row['id'] ?? '', $skus);
        $product = $entry === null ? null : ProductService::of($entry);
        /** @var Collection<string, Variant> $existing */
        $existing = $product === null ? collect() : $product->variants->keyBy(fn (Variant $variant): string => mb_strtolower((string) $variant->sku));
        $taken = Variant::query()->whereIn('sku', $skus)->where('product_id', '!=', $product->id ?? '')->pluck('sku')->all();

        if ($taken !== []) {
            return (string) __('shop.import.sku_taken', ['sku' => implode(', ', Value::strings($taken))]);
        }

        // The options of a variable product, with the ids it had.
        $options = [];
        $known = $this->knownIds($product);

        for ($n = 1; $isVariable && isset($row["attr{$n}_name"]); $n++) {
            if ($row["attr{$n}_name"] === '' || count($options) >= ProductService::MAX_OPTIONS) {
                continue;
            }

            $name = mb_substr($row["attr{$n}_name"], 0, 60);
            $id = $known[mb_strtolower($name)] ?? self::id();
            $values = array_slice(ProductCsv::split($row["attr{$n}_values"] ?? ''), 0, ProductService::MAX_VALUES);
            $options[] = ['n' => $n, 'id' => $id, 'name' => $name, 'values' => array_map(fn (string $value): array => ['id' => $known[mb_strtolower($name).'|'.mb_strtolower($value)] ?? self::id(), 'name' => mb_substr($value, 0, 60)], $values)];
        }

        $tracks = array_any($rows, fn (array $item): bool => ctype_digit($item['stock'] ?? ''));
        $variants = [];
        $seen = [];

        foreach (array_slice($rows, 0, ProductService::MAX_VARIANTS) as $item) {
            $values = [];

            foreach ($options as $option) {
                $value = mb_strtolower($item["attr{$option['n']}_values"] ?? '');
                $found = array_find($option['values'], fn (array $candidate): bool => mb_strtolower($candidate['name']) === $value);

                if ($found === null) {
                    $notes[] = (string) __('shop.import.any_value', ['line' => $item['_line'] ?? $group['line']]);

                    continue 2;
                }

                $values[] = $found['id'];
            }

            $choice = implode('-', $values);

            if (isset($seen[$choice])) {
                continue;
            }

            $seen[$choice] = true;
            $sku = ($item['sku'] ?? '') === '' ? null : mb_substr($item['sku'], 0, 64);
            $old = $sku === null ? null : $existing->get(mb_strtolower($sku));
            $stock = ctype_digit($item['stock'] ?? '') ? min(10_000_000, (int) $item['stock']) : 0;
            $variants[] = [
                'id' => $old?->id,
                'values' => $values,
                'sku' => $sku,
                'price' => $this->price($item['regular_price'] ?? '', $import->gross, $rate),
                'sale_price' => $this->price($item['sale_price'] ?? '', $import->gross, $rate),
                // The number of the file is the stock now.
                'stock' => $stock,
                'stock_before' => $old->stock ?? 0,
                'weight' => $this->grams($item) ?? $this->grams($row),
                'media' => $old?->media_id,
                // Out of stock where nobody counted it: not for sale.
                'enabled' => $tracks || ($item['in_stock'] ?? '1') !== '0',
            ];
        }

        if ($variants === []) {
            return (string) __('shop.import.no_variations');
        }

        // A sale price not lower than the price is no sale.
        foreach ($variants as $index => $variant) {
            if ($variant['sale_price'] !== null && ($variant['price'] === null || Price::parse($variant['sale_price']) >= Price::parse($variant['price']))) {
                $variants[$index]['sale_price'] = null;
            }
        }

        $saleRow = array_find([$row, ...$rows], fn (array $item): bool => ($item['sale_from'] ?? '') !== '' || ($item['sale_until'] ?? '') !== '') ?? [];
        $title = mb_substr($row['name'], 0, 255);
        $isNew = $entry === null;
        $entry ??= $this->entries->create($type, $title, $user, locale: $this->locales->default());
        $fields = $entry->fields ?? [];
        $input = $fields;

        if (array_key_exists('short_description', $row)) {
            $input[ProductMarkup::SUMMARY] = mb_substr(trim(html_entity_decode(strip_tags($row['short_description']), ENT_QUOTES | ENT_HTML5)), 0, 600);
        }

        if (array_key_exists('description', $row)) {
            $input['leiras'] = $row['description'];
        }

        $this->entries->update($entry, new EntryInput(
            title: $title,
            slug: $entry->slug,
            fields: $this->fieldSet->normalize($type->fields, $input, $fields, true),
            terms: array_key_exists('categories', $row) ? [...$this->currentTerms($entry, $type), 'product_category' => $this->categories($row['categories'])] : $this->currentTerms($entry, $type),
            status: ($row['published'] ?? '1') === '1' ? EntryStatus::Published : EntryStatus::Draft,
            publishedAt: $entry->published_at === null ? null : $entry->published_at->toImmutable(),
        ), $user);

        $this->products->save($entry, [
            'kind' => $kind,
            'vat' => $vat,
            'track_stock' => $tracks,
            'no_withdrawal' => $product->no_withdrawal ?? false,
            'options' => array_map(fn (array $option): array => ['id' => $option['id'], 'name' => $option['name'], 'values' => $option['values']], $options),
            'variants' => $variants,
            'sale_from' => $this->date($saleRow['sale_from'] ?? ''),
            'sale_until' => $this->date($saleRow['sale_until'] ?? ''),
            'downloads' => [],
            'fields' => [],
        ], $user);

        if (str_contains($wooType, 'downloadable')) {
            $notes[] = (string) __('shop.import.no_download');
        }

        $this->queueImages($entry, $row, $isVariable ? $rows : [], $import);

        if ($notes !== []) {
            $import->problems = [...$import->problems ?? [], ...array_map(fn (string $note): string => (string) __('shop.import.line', ['line' => $group['line'], 'text' => $note]), array_unique($notes))];
        }

        return $isNew ? 'created' : 'updated';
    }

    /**
     * @param  array<string, string>  $row
     * @param  list<array<string, string>>  $variations
     */
    private function queueImages(Entry $entry, array $row, array $variations, ShopImport $import): void
    {
        $urls = array_slice(ProductCsv::split($row['images'] ?? ''), 0, self::MAX_IMAGES);
        $choices = ProductService::of($entry)?->variants->keyBy(fn (Variant $variant): string => mb_strtolower((string) $variant->sku));
        $variants = [];

        foreach ($variations as $item) {
            $url = ProductCsv::split($item['images'] ?? '')[0] ?? null;
            $variant = $choices?->get(mb_strtolower($item['sku'] ?? ''));

            if ($url !== null && $variant !== null) {
                $variants[$variant->id] = $url;
            }
        }

        if ($urls !== [] || $variants !== []) {
            ImportImages::dispatch($import->id, $entry->id, $urls, $variants);
        }
    }

    /** @param list<string> $skus */
    private function find(string $id, array $skus): ?Entry
    {
        $locale = $this->locales->default();

        if (preg_match('/^[0-9a-z]{26}$/', $id) === 1) {
            $entry = Entry::query()->where('type', ProductService::TYPE)->where('locale', $locale)->find($id);

            if ($entry !== null) {
                return $entry;
            }
        }

        $group = $skus === [] ? null : Product::query()->whereHas('variants', fn ($query) => $query->whereIn('sku', $skus))->value('translation_group');

        return $group === null ? null : Entry::query()->where('type', ProductService::TYPE)->where('translation_group', $group)->where('locale', $locale)->first();
    }

    /** @return array<string, string> the ids of the options ("méret") and values ("méret|s") a product had */
    private function knownIds(?Product $product): array
    {
        $locale = $this->locales->default();
        $known = [];

        foreach ($product->options ?? [] as $option) {
            $name = mb_strtolower(Product::nameIn($option['name'], $locale, $locale));
            $known[$name] = $option['id'];

            foreach ($option['values'] as $value) {
                $known[$name.'|'.mb_strtolower(Product::nameIn($value['name'], $locale, $locale))] = $value['id'];
            }
        }

        return $known;
    }

    /**
     * "A > B, C": made where they are missing.
     *
     * @return list<string> term ids
     */
    private function categories(string $list): array
    {
        $taxonomy = $this->schema->get()->taxonomy('product_category');

        if ($taxonomy === null) {
            return [];
        }

        $ids = [];

        foreach (array_slice(ProductCsv::split($list), 0, 20) as $path) {
            $parent = null;

            foreach (array_slice(array_values(array_filter(array_map('trim', explode('>', $path)))), 0, 5) as $name) {
                $name = mb_substr($name, 0, 100);
                $term = Term::query()->where('taxonomy', 'product_category')->where('locale', $this->locales->default())->where('parent_id', $parent)->where('name', $name)->first()
                    ?? $this->terms->save(null, $taxonomy, $name, '', $parent, null, [], $this->locales->default());
                $parent = $term->id;
            }

            if ($parent !== null) {
                $ids[] = $parent;
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array<string, list<string>> */
    private function currentTerms(Entry $entry, ContentType $type): array
    {
        $terms = DB::table('entry_term')->join('terms', 'terms.id', '=', 'entry_term.term_id')->where('entry_id', $entry->id)->orderBy('entry_term.sort_order')->get(['terms.id', 'terms.taxonomy']);
        $result = array_fill_keys($type->taxonomies, []);

        foreach ($terms as $term) {
            $result[Value::string($term->taxonomy)][] = Value::string($term->id);
        }

        return $result;
    }

    /** The key of the shop's rate that fits the tax class; the first one when none does. */
    private function vat(string $class): string
    {
        $class = mb_strtolower(trim($class));

        foreach ($this->shop->rates() as $rate) {
            if ($class !== '' && ($class === mb_strtolower($rate['key']) || $class === mb_strtolower($rate['name']))) {
                return $rate['key'];
            }
        }

        return $this->shop->rates()[0]['key'];
    }

    /** Net, as ProductService takes it. */
    private function price(string $value, bool $gross, int $rate): ?string
    {
        $decimal = ProductCsv::decimal($value);
        $amount = $decimal === null ? null : Price::parse($decimal);

        return $amount === null ? null : Price::decimal($gross ? Price::net($amount, $rate) : $amount);
    }

    /** @param array<string, string> $row */
    private function grams(array $row): ?int
    {
        $kg = ProductCsv::decimal($row['weight'] ?? '');
        $grams = ProductCsv::decimal($row['weight_g'] ?? '');

        return match (true) {
            $grams !== null => min(10_000_000, (int) round((float) $grams)),
            $kg !== null => min(10_000_000, (int) round((float) $kg * 1000)),
            default => null,
        };
    }

    private function date(string $value): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }

        try {
            return $this->time->fromInput($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function type(): ContentType
    {
        $type = $this->schema->get()->type(ProductService::TYPE);

        if ($type === null) {
            throw new \RuntimeException('No product type.');
        }

        return $type;
    }

    private static function id(): string
    {
        return strtolower(Str::random(8));
    }
}
