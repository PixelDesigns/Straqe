<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\EmbedSource;
use App\Content\Embeds\PreviewableEmbed;
use App\Content\Views\ModulePages;
use Illuminate\Http\Request;

/**
 * The pages of the shop in a builder template ("Bolt oldala" element): the
 * cart, the checkout … Only on its own page is there anything; the canvas
 * draws it from sample data.
 */
final readonly class ShopPageEmbed implements EmbedSource, PreviewableEmbed
{
    public const string KIND = 'shop-page';

    public const array PAGES = ['cart', 'checkout', 'summary', 'order', 'account', 'withdrawal'];

    public function __construct(private ModulePages $pages, private ShopPages $shop, private AccountPages $account, private WithdrawalPage $withdrawal) {}

    public static function key(string $page): string
    {
        return self::KIND.':'.$page;
    }

    public function options(): array
    {
        return array_map(fn (string $page): array => ['id' => $page, 'name' => (string) __("shop_public.pages.{$page}")], self::PAGES);
    }

    public function render(string $id): string
    {
        return $this->pages->showing(self::key($id)) ?? '';
    }

    public function preview(string $id): string
    {
        return match ($id) {
            'account' => $this->account->sample(),
            'withdrawal' => $this->withdrawal->sample(),
            default => in_array($id, self::PAGES, true) ? $this->shop->sample($id) : '',
        };
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, status: 404);
    }
}
