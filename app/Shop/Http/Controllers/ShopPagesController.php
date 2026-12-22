<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\PublicUrls;
use App\Core\Modules\ModuleState;
use App\Shop\Storefront\AccountPages;
use App\Shop\Storefront\ShopPageEmbed;
use App\Shop\Storefront\ShopPages;
use App\Shop\Storefront\WithdrawalPage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Webshop → Bolti oldalak: where they are, and their builder templates (D-121). */
final readonly class ShopPagesController
{
    public function index(Request $request, PublicUrls $urls, ModuleState $modules): Response
    {
        $addresses = [
            'cart' => '/'.ShopPages::CART,
            'checkout' => '/'.ShopPages::CHECKOUT,
            'summary' => '/'.ShopPages::CHECKOUT.'/'.ShopPages::SUMMARY,
            'order' => null,
            'account' => '/'.AccountPages::PATH,
            'withdrawal' => '/'.WithdrawalPage::PATH,
        ];
        $canDesign = $modules->isModuleEnabled('builder') && $request->user()?->can('developer.builder') === true;

        return Inertia::render('shop/Pages', [
            'pages' => array_map(fn (string $page): array => [
                'id' => $page,
                'name' => (string) __("shop_public.pages.{$page}"),
                'url' => $addresses[$page] === null ? null : $urls->to($addresses[$page]),
                // The builder's own address: the Shop does not know the builder, only where it is.
                'edit' => $canDesign ? '/'.trim(config()->string('cms.admin_path'), '/').'/module-pages/'.ShopPageEmbed::KIND.'/'.$page : null,
            ], ShopPageEmbed::PAGES),
        ]);
    }
}
