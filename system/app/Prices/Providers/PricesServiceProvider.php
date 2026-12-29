<?php

declare(strict_types=1);

namespace App\Prices\Providers;

use App\Content\Embeds\Embeds;
use App\Content\Locales;
use App\Content\Placeholders;
use App\Core\Access\CapabilityRegistry;
use App\Core\Modules\Modules;
use App\Core\Navigation\Navigation;
use App\Prices\PriceEmbed;
use App\Prices\PriceList;
use App\Prices\Shop\ShopPrices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

/** The Price list module (D-180): prices in one place, by a sign in any text, in the shop, and as an element. */
class PricesServiceProvider extends ServiceProvider
{
    public function boot(CapabilityRegistry $capabilities, Navigation $navigation, Placeholders $placeholders, Embeds $embeds): void
    {
        $capabilities->register('prices', ['prices.manage']);
        $navigation->register('content', 'prices', 'prices.index', 'tag', 'prices.manage', 935);

        $prices = fn (): PriceList => $this->app->make(PriceList::class);
        $placeholders->add(PriceList::KIND, fn (string $key, string $locale): ?string => $prices()->text($key, $locale));
        $embeds->add(PriceEmbed::KIND, $this->app->make(PriceEmbed::class));

        // What the editors offer next to a text; the canvas of the builder shows the prices by it.
        Inertia::share('priceList', fn (Request $request): array => $request->user() !== null && $request->routeIs('content.*', 'builder.*') ? $this->offered($prices()) : []);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/prices.php'));
        }

        // Before the shop's own pages are drawn, and only while the shop is on.
        if ($this->app->make(Modules::class)->isEnabled('shop')) {
            $this->app->make(ShopPrices::class)->boot();
        }
    }

    /** @return list<array{name: string, items: list<array{id: string, name: string, texts: array<string, string>}>}> */
    private function offered(PriceList $prices): array
    {
        $locales = $this->app->make(Locales::class);
        $currency = $prices->currency();

        return array_map(fn (array $group): array => [
            'name' => $prices->in($group['name'], $locales->default()),
            'items' => array_map(fn (array $item): array => [
                'id' => $item['id'],
                'name' => $prices->in($item['name'], $locales->default()),
                'texts' => array_combine($locales->all(), array_map(fn (string $locale): string => $prices->shown($item, $locale, $currency), $locales->all())),
            ], $group['items']),
        ], $prices->groups());
    }
}
