<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\EmbedSource;
use App\Content\PublicUrls;
use Illuminate\Http\Request;

/** The cart's link for the header; the number comes from a cookie by its script, so the page can be stored. */
final readonly class CartEmbed implements EmbedSource
{
    public const string KIND = 'cart';

    public const string ID = 'site';

    public function __construct(private PublicUrls $urls) {}

    public function options(): array
    {
        return [['id' => self::ID, 'name' => (string) __('shop_public.cart.title')]];
    }

    public function render(string $id): string
    {
        return '<a class="b-cart-anchor" href="'.e($this->urls->to('/'.ShopPages::CART)).'"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 10a4 4 0 0 1-8 0"/><path d="M3.103 6.034h17.794"/><path d="M3.4 5.467a2 2 0 0 0-.4 1.2V20a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6.667a2 2 0 0 0-.4-1.2l-2-2.667A2 2 0 0 0 17 2H7a2 2 0 0 0-1.6.8z"/></svg><span>'.e(__('shop_public.cart.title')).'</span><span class="b-cart-count" data-cms-cart-count hidden></span></a>';
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, status: 404);
    }
}
