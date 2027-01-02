<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\SchemaRepository;
use App\Content\Views\Listing;
use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Products\ProductService;
use App\Shop\ShopSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The filter of the product lists: "?t[meret][]=s&ar_tol=1000&keszleten=1&rendezes=olcso".
 * A plain form, so it works without a script and every choice has an address.
 * One variant has to fit all of it: a red shirt in size S, not a red one and a small one.
 */
final readonly class ProductFilter
{
    public const string CATEGORY = 'product_category';

    private const array ORDERS = ['uj', 'olcso', 'draga', 'nev'];

    private const int MAX_OPTIONS = 10;

    private const int MAX_VALUES = 50;

    public function __construct(private ShopSettings $shop, private Locales $locales, private PublicUrls $urls, private SchemaRepository $schema) {}

    /** @param array<mixed> $query */
    public function listing(array $query): Listing
    {
        $asked = $this->clean($query);
        $order = $asked['rendezes'] ?? null;

        return new Listing(
            $asked,
            fn (Builder $entries) => $this->narrow($entries, $asked),
            $order === null ? null : fn (Builder $entries) => $this->order($entries, $order),
        );
    }

    public function markup(string $address, ?string $termId, Listing $listing): string
    {
        $asked = $listing->query;
        $options = $this->options($termId);
        $html = $this->categories($termId);

        foreach ($options as $slug => $option) {
            $html .= '<fieldset><legend>'.e($option['name']).'</legend><div class="b-product-filter-values">';

            foreach ($option['values'] as $value => $name) {
                $checked = in_array((string) $value, Value::array(data_get($asked, ['t', $slug])), true);
                $html .= '<label><input type="checkbox" name="t['.e($slug).'][]" value="'.e((string) $value).'"'.($checked ? ' checked' : '').'> '.e($name).'</label>';
            }

            $html .= '</div></fieldset>';
        }

        $range = $this->range($termId);

        if ($range !== null && $range[0] !== $range[1]) {
            $html .= '<fieldset><legend>'.e(__('shop_public.price')).'</legend><div class="b-product-filter-price">';

            foreach (['ar_tol' => $range[0], 'ar_ig' => $range[1]] as $key => $amount) {
                // A label that stays: the example in the field goes away with the first key.
                $html .= '<label><span>'.e(__("shop_public.{$key}")).'</span><input type="text" inputmode="decimal" name="'.$key.'" value="'.e(Value::string($asked[$key] ?? '')).'" placeholder="'.e(Price::format($amount, $this->shop->currency(), $this->locales->current())).'"></label>';
            }

            $html .= '</div></fieldset>';
        }

        $html .= '<label class="b-product-filter-check"><input type="checkbox" name="keszleten" value="1"'.(isset($asked['keszleten']) ? ' checked' : '').'> '.e(__('shop_public.in_stock_only')).'</label>'
            .'<label class="b-product-filter-order"><span>'.e(__('shop_public.sort')).'</span><select class="b-product-select" name="rendezes">'
            .implode('', array_map(fn (string $order): string => '<option value="'.$order.'"'.(($asked['rendezes'] ?? 'uj') === $order ? ' selected' : '').'>'.e(__("shop_public.orders.{$order}")).'</option>', self::ORDERS)).'</select></label>'
            .'<div class="b-product-filter-buttons"><button type="submit">'.e(__('shop_public.filter')).'</button>'.($asked === [] ? '' : '<a href="'.e($address).'">'.e(__('shop_public.clear')).'</a>').'</div>';

        return '<form class="b-product-filter-form" action="'.e($address).'" method="get" data-cms-filter'.($asked === [] ? '' : ' data-active').'><details open><summary>'.e(__('shop_public.filters')).'</summary>'.$html.'</details></form>';
    }

    /**
     * Only what can be asked, each in its one form; what means nothing is left out.
     *
     * @param  array<mixed>  $query
     * @return array{t?: array<string, list<string>>, ar_tol?: string, ar_ig?: string, keszleten?: string, rendezes?: string}
     */
    private function clean(array $query): array
    {
        $slug = fn (mixed $value): bool => is_string($value) && preg_match('/^[a-z0-9-]{1,60}$/', $value) === 1;
        /** @var array{t?: array<string, list<string>>, ar_tol?: string, ar_ig?: string, keszleten?: string, rendezes?: string} $asked */
        $asked = [];

        foreach (array_slice(Value::array($query['t'] ?? null), 0, self::MAX_OPTIONS, true) as $option => $values) {
            $values = array_values(array_unique(array_filter(Value::strings(array_slice(Value::array($values), 0, self::MAX_VALUES)), $slug)));

            if ($slug((string) $option) && $values !== []) {
                $asked['t'][(string) $option] = $values;
            }
        }

        foreach (['ar_tol', 'ar_ig'] as $key) {
            $amount = is_string($query[$key] ?? null) ? self::amount($query[$key]) : null;

            if ($amount !== null) {
                $asked[$key] = Price::decimal($amount);
            }
        }

        if (($query['keszleten'] ?? null) === '1') {
            $asked['keszleten'] = '1';
        }

        // The first one is the list's own order.
        if (is_string($query['rendezes'] ?? null) && in_array($query['rendezes'], array_slice(self::ORDERS, 1), true)) {
            $asked['rendezes'] = $query['rendezes'];
        }

        return $asked;
    }

    /** "9 990", "12,50", "12.50". */
    private static function amount(string $text): ?int
    {
        return Price::parse(str_replace(',', '.', (string) preg_replace('/\s+/u', '', mb_substr($text, 0, 20))));
    }

    /**
     * @param  Builder<Entry>  $entries
     * @param  array{t?: array<string, list<string>>, ar_tol?: string, ar_ig?: string, keszleten?: string, rendezes?: string}  $asked
     */
    private function narrow(Builder $entries, array $asked): void
    {
        $from = Price::parse($asked['ar_tol'] ?? '');
        $to = Price::parse($asked['ar_ig'] ?? '');

        if (! isset($asked['t']) && $from === null && $to === null && ! isset($asked['keszleten'])) {
            return;
        }

        $entries->whereExists(function (QueryBuilder $variants) use ($asked, $from, $to): void {
            self::variants($variants)->whereColumn('sp.translation_group', 'entries.translation_group')
                ->when($from !== null, fn (QueryBuilder $query) => $query->where('sv.gross_price', '>=', $from))
                ->when($to !== null, fn (QueryBuilder $query) => $query->where('sv.gross_price', '<=', $to))
                ->when(isset($asked['keszleten']), fn (QueryBuilder $query) => $query->where(fn (QueryBuilder $stock) => $stock->where('sp.track_stock', false)->orWhere('sv.stock', '>', 0)));

            foreach ($asked['t'] ?? [] as $option => $values) {
                $variants->whereExists(fn (QueryBuilder $choices) => $choices->from('shop_variant_choices as sc')->whereColumn('sc.variant_id', 'sv.id')
                    ->where('sc.locale', $this->locales->current())->where('sc.option_slug', $option)->whereIn('sc.value_slug', $values));
            }
        });
    }

    /** @param Builder<Entry> $entries */
    private function order(Builder $entries, string $order): void
    {
        if ($order === 'nev') {
            $entries->orderBy('title')->orderBy('id');

            return;
        }

        $variants = fn (): QueryBuilder => self::variants(DB::query())->whereColumn('sp.translation_group', 'entries.translation_group');
        // Those without a price come last either way.
        $entries->orderBy($variants()->selectRaw('min(sv.gross_price) is null'))
            ->orderBy($variants()->selectRaw('min(sv.gross_price)'), $order === 'olcso' ? 'asc' : 'desc')->orderBy('id');
    }

    /** What can be bought: on, and with a price. */
    private static function variants(QueryBuilder $query): QueryBuilder
    {
        return $query->from('shop_variants as sv')->join('shop_products as sp', 'sp.id', '=', 'sv.product_id')
            ->where('sv.enabled', true)->whereNotNull('sv.gross_price');
    }

    /** The variants of the whole list, whatever was asked. */
    private function listed(?string $termId): QueryBuilder
    {
        return self::variants(DB::query())->whereExists(function (QueryBuilder $entries) use ($termId): void {
            $entries->from('entries')->whereColumn('entries.translation_group', 'sp.translation_group')
                ->where('entries.type', ProductService::TYPE)->where('entries.locale', $this->locales->current())
                ->where('entries.status', EntryStatus::Published->value)
                ->where(fn (QueryBuilder $query) => $query->whereNull('entries.published_at')->orWhere('entries.published_at', '<=', now()))
                ->when($termId !== null, fn (QueryBuilder $query) => $query->whereExists(fn (QueryBuilder $terms) => $terms->from('entry_term')->whereColumn('entry_term.entry_id', 'entries.id')->where('entry_term.term_id', $termId)));
        });
    }

    /** @return array<string, array{name: string, values: array<array-key, string>}> */
    private function options(?string $termId): array
    {
        $rows = $this->listed($termId)->join('shop_variant_choices as sc', 'sc.variant_id', '=', 'sv.id')->where('sc.locale', $this->locales->current())
            ->groupBy('sc.option_slug', 'sc.value_slug')
            ->selectRaw('sc.option_slug, sc.value_slug, min(sc.option_name) as option_name, min(sc.value_name) as value_name, min(sc.position) as position')
            ->orderBy('option_name')->orderBy('position')->orderBy('value_name')->limit(500)->get();
        $options = [];

        foreach ($rows as $row) {
            $slug = Value::string($row->option_slug);
            $options[$slug] ??= ['name' => Value::string($row->option_name), 'values' => []];

            if (count($options[$slug]['values']) < self::MAX_VALUES) {
                $options[$slug]['values'][Value::string($row->value_slug)] = Value::string($row->value_name);
            }
        }

        return array_slice($options, 0, self::MAX_OPTIONS, true);
    }

    /** @return array{int, int}|null */
    private function range(?string $termId): ?array
    {
        $row = $this->listed($termId)->selectRaw('min(sv.gross_price) as lowest, max(sv.gross_price) as highest')->first();

        return $row === null || $row->lowest === null ? null : [Value::int($row->lowest), Value::int($row->highest)];
    }

    /** Links to the categories inside this one, or to the top ones. */
    private function categories(?string $termId): string
    {
        $taxonomy = $this->schema->get()->taxonomy(self::CATEGORY);

        if ($taxonomy === null || ! $taxonomy->public) {
            return '';
        }

        $terms = Term::query()->where('taxonomy', self::CATEGORY)->where('locale', $this->locales->current())->where('parent_id', $termId)->orderBy('sort_order')->orderBy('name')->limit(100)->get();

        return $terms->isEmpty() ? '' : '<nav aria-label="'.e(__('shop_public.categories')).'"><ul>'.$terms->map(
            fn (Term $term): string => '<li><a href="'.e((string) $this->urls->term($taxonomy, $term->slug, $term->locale)).'">'.e($term->name).'</a></li>',
        )->implode('').'</ul></nav>';
    }
}
