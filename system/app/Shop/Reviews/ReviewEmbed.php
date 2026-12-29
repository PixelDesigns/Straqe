<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\Embeds;
use App\Content\Embeds\EmbedSource;
use App\Content\Embeds\PreviewableEmbed;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Shop\Customers\CustomerService;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Request;

/**
 * The reviews under the page of a product, by themselves or where a template
 * puts them ("product-reviews" element, with the id PAGE).
 */
#[Singleton]
final class ReviewEmbed implements EmbedSource, PreviewableEmbed
{
    public const string KIND = 'product-reviews';

    /** Of the product whose page it is. */
    public const string PAGE = 'page';

    /** @var array<string, true> pages that show them with an element */
    private array $placed = [];

    public function __construct(
        private readonly ReviewSettings $settings,
        private readonly ReviewMarkup $markup,
        private readonly ReviewForm $form,
        private readonly CustomerService $customers,
        private readonly Embeds $embeds,
        private readonly PublicUrls $urls,
    ) {}

    public function options(): array
    {
        return [['id' => self::PAGE, 'name' => (string) __('shop_public.reviews.title')]];
    }

    public function render(string $id): string
    {
        $isElement = $id === self::PAGE;
        $id = $isElement ? (string) $this->embeds->entry() : $id;

        // Under the page only when no element shows them already.
        if (! $this->settings->isEnabled() || $id === '' || (! $isElement && isset($this->placed[$id]))) {
            return '';
        }

        $entry = Entry::query()->where('type', ProductService::TYPE)->find($id);

        if ($entry === null) {
            return '';
        }

        if ($isElement) {
            $this->placed[$id] = true;
        }

        $html = $this->markup->section($entry->translation_group, $this->embeds->state(self::KIND, $entry->id), $this->embeds->page(), self::KIND.':'.$entry->id);

        return $isElement ? $html : '<style>'.ReviewMarkup::css().'</style><section class="b-product-reviews" data-under>'.$html.'</section>';
    }

    public function preview(string $id): string
    {
        return $this->markup->sample();
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        $entry = $this->settings->isEnabled() && $this->settings->everyone()
            ? Entry::query()->where('type', ProductService::TYPE)->where('status', EntryStatus::Published)->open()->find($id) : null;

        if ($entry === null) {
            return new EmbedResult(false, status: 404);
        }

        $result = $this->form->receive($request, $entry->translation_group, $this->boughtWith($entry->translation_group, $request));

        // Back to where the form was, not to the top of the page.
        return $result->ok ? new EmbedResult(true, $result->message, $this->urls->entry($entry).'?kuldve='.rawurlencode(self::KIND.':'.$entry->id).'#ertekeles-urlap') : $result;
    }

    /** The order of the signed-in customer it came with, if there is one without a review. */
    private function boughtWith(string $group, Request $request): ?Order
    {
        $customer = $this->customers->current($request);

        return $customer === null ? null : Order::query()->bought()->where('customer_id', $customer->id)->whereNull('anonymized_at')
            ->whereHas('lines', fn ($lines) => $lines->where('kind', 'item')->whereHas('variantModel.product', fn ($product) => $product->where('translation_group', $group)))
            ->whereNotIn('id', Review::query()->select('order_id')->whereNotNull('order_id')->where('product_group', $group))
            ->latest('created_at')->first();
    }
}
