<?php

declare(strict_types=1);

namespace App\Prices\Shop;

use App\Content\Models\Entry;
use App\Core\Money\Price;
use App\Prices\Places;
use App\Prices\PriceList;
use App\Prices\PricesPublished;
use App\Shop\Extensions\ShopExtensions;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use App\Shop\ShopSettings;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;

/** The price list and the webshop: a variant can take its price from the list. Loaded only while both are on. */
final readonly class ShopPrices
{
    public function __construct(private Application $app, private PriceList $prices, private Places $places, private ShopExtensions $shop) {}

    public function boot(): void
    {
        $this->prices->followCurrency(fn (): string => $this->app->make(ShopSettings::class)->currency());
        $this->shop->takePricesFrom($this->choices(...), fn (string $key): ?int => Price::parse((string) ($this->prices->find($key)['amount'] ?? '')));
        $this->places->add($this->products(...));
        Event::listen(fn (PricesPublished $event) => $this->app->make(ProductService::class)->followPrices());
    }

    /** @return list<array{key: string, name: string, gross: string, shown: string}> */
    private function choices(): array
    {
        $locale = app()->getLocale();
        $choices = [];

        foreach ($this->prices->groups() as $group) {
            foreach ($group['items'] as $item) {
                if ($item['amount'] !== null) {
                    $choices[] = ['key' => $item['id'], 'name' => $this->prices->in($group['name'], $locale).': '.$this->prices->in($item['name'], $locale), 'gross' => $item['amount'], 'shown' => Price::format((int) Price::parse($item['amount']), $this->prices->currency())];
                }
            }
        }

        return $choices;
    }

    /** @return array<string, list<array{title: string, type: string, url: string}>> */
    private function products(): array
    {
        $variants = Variant::query()->whereNotNull('price_key')->with('product:id,translation_group')->get(['id', 'product_id', 'price_key']);
        $entries = Entry::query()->where('type', ProductService::TYPE)->whereIn('translation_group', $variants->pluck('product.translation_group')->unique())->orderBy('created_at')->get(['id', 'type', 'title', 'translation_group'])->unique('translation_group')->keyBy('translation_group');
        $places = [];

        foreach ($variants as $variant) {
            $entry = $entries->get($variant->product->translation_group);

            if ($entry !== null) {
                $places[(string) $variant->price_key][$entry->id] = ['title' => $entry->title, 'type' => (string) __('prices.product'), 'url' => route('content.edit', [$entry->type, $entry->id], false)];
            }
        }

        return array_map(array_values(...), $places);
    }
}
