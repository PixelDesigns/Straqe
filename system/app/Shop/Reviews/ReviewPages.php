<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Content\Embeds\EmbedResult;
use App\Content\Views\ModulePage;
use App\Shop\Orders\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** "/ertekeles/{link of an order}": its products to review; "/ertekeles/kep/{photo}": a picture of a shown review. */
final readonly class ReviewPages
{
    public const string PATH = 'ertekeles';

    public const string PHOTO = 'kep';

    public function __construct(private Invitations $invitations, private ReviewForm $form, private ReviewMarkup $markup) {}

    public function show(Request $request, string $rest): ModulePage|Response|null
    {
        if (str_starts_with($rest, self::PHOTO.'/')) {
            return $this->photo(substr($rest, strlen(self::PHOTO) + 1));
        }

        $order = $this->invitations->order($rest);

        if ($order === null) {
            return null;
        }

        $products = $this->invitations->waiting($order);
        $address = $this->invitations->address($order);
        $sent = null;
        $which = null;

        if ($request->isMethod('POST')) {
            $which = array_find($products, fn ($product): bool => $product->translation_group === $request->input('product'));
            $sent = $which === null ? new EmbedResult(false, (string) __('shop_public.reviews.already'), status: 422) : $this->form->receive($request, $which->translation_group, $order);

            if ($sent->ok) {
                // A reload must not send it again.
                return new RedirectResponse($address.'?kesz=1', 303);
            }
        }

        $e = fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<style>'.trim((string) file_get_contents(resource_path('shop/checkout.css'))).ReviewMarkup::css().'</style><div class="shop shop-narrow b-review-page"><h1>'.$e((string) __('shop_public.reviews.page')).'</h1>'
            .($request->query('kesz') === '1' && $sent === null ? '<p class="b-review-thanks" role="status">'.$e((string) __('shop_public.reviews.thanks')).'</p>' : '')
            .($which === null && $sent !== null ? '<p class="shop-error" role="alert">'.$e($sent->message).'</p>' : '')
            .'<p>'.$e((string) __($products === [] ? 'shop_public.reviews.all_done' : 'shop_public.reviews.page_help', ['number' => $order->number])).'</p>';

        foreach ($products as $index => $product) {
            $state = $which?->id === $product->id ? $sent : null;
            $html .= '<details class="b-review-one"'.($state !== null || count($products) === 1 ? ' open' : '').'><summary>'.$e($product->title).'</summary>'.$this->markup->form($state, $address, ['product' => $product->translation_group], "termek-{$index}").'</details>';
        }

        return new ModulePage((string) __('shop_public.reviews.page'), $html.'</div>', $sent->status ?? 200, private: true);
    }

    /** On the page of an order: the way to its reviews. */
    public function orderSection(Order $order): string
    {
        if (! $this->invitations->isOpen($order) || $this->invitations->waiting($order) === []) {
            return '';
        }

        return '<section class="shop-block"><h2>'.e(__('shop_public.reviews.page')).'</h2><p>'.e(__('shop_public.reviews.order_help')).'</p><p><a class="b-button" href="'.e($this->invitations->address($order)).'">'.e(__('shop_public.reviews.write')).'</a></p></section>';
    }

    private function photo(string $name): ?BinaryFileResponse
    {
        if (preg_match('/^([0-9a-z]{26})(-s)?\.(webp|jpg)$/', $name, $match) !== 1) {
            return null;
        }

        $photo = ReviewPhoto::query()->where('extension', $match[3])->whereHas('review', fn ($review) => $review->where('status', Review::APPROVED))->find($match[1]);

        return $photo === null ? null : self::file($photo, $match[2] !== '', 'public, max-age=86400');
    }

    public static function file(ReviewPhoto $photo, bool $small, string $cache): ?BinaryFileResponse
    {
        $path = ReviewPhotos::path($photo->id, $photo->extension, $small);

        return is_file($path) ? new BinaryFileResponse($path, headers: ['Content-Type' => $photo->extension === 'webp' ? 'image/webp' : 'image/jpeg', 'Cache-Control' => $cache, 'X-Content-Type-Options' => 'nosniff']) : null;
    }
}
