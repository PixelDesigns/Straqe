<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Content\Embeds\EmbedResult;
use App\Content\Locales;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Shop\Orders\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Reads a review sent from the page of a product or from the link of an order. */
final readonly class ReviewForm
{
    /** Faster than this from opening the form to sending, only a robot is. */
    public const int MIN_MILLISECONDS = 3000;

    public const int PER_HOUR = 10;

    public const int MAX_BODY = 3000;

    public function __construct(private ReviewSettings $settings, private ReviewService $reviews, private ReviewPhotos $photos, private Locales $locales) {}

    /** @param Order|null $order it was bought with */
    public function receive(Request $request, string $group, ?Order $order): EmbedResult
    {
        $text = fn (string $name): string => is_string($value = $request->input($name)) ? trim((string) preg_replace('/[^\P{C}\n]+/u', '', str_replace("\r\n", "\n", $value))) : '';
        $old = ['name' => str_replace("\n", ' ', $text('name')), 'body' => $text('body'), 'rating' => $text('rating')];
        $key = 'review:'.ClientIp::key($request);

        if (! SameOrigin::passes($request) || RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            return new EmbedResult(false, (string) __('shop_public.reviews.too_many'), old: $old, status: 429);
        }

        $elapsed = $request->input('_elapsed');

        // A robot gets the same thanks, but nothing is kept. A buyer came with the link of an order.
        if ($text('_website') !== '' || ($order === null && ((is_numeric($elapsed) && (int) $elapsed < self::MIN_MILLISECONDS) || preg_match('~https?://|www\.~i', $old['body']) === 1))) {
            RateLimiter::hit($key, 3600);

            return new EmbedResult(true, (string) __('shop_public.reviews.thanks'));
        }

        $errors = [];

        if (! in_array($old['rating'], ['1', '2', '3', '4', '5'], true)) {
            $errors['rating'] = (string) __('shop_public.reviews.errors.rating');
        }

        if ($old['name'] === '' || mb_strlen($old['name']) > 100) {
            $errors['name'] = (string) __('shop_public.reviews.errors.name');
        }

        if (mb_strlen($old['body']) > self::MAX_BODY) {
            $errors['body'] = (string) __('shop_public.reviews.errors.body', ['max' => self::MAX_BODY]);
        }

        $sent = $this->settings->photos() ? $request->file('photos') : null;
        $files = is_array($sent) ? array_values($sent) : [];

        if (count($files) > ReviewPhotos::MAX) {
            $errors['photos'] = (string) __('shop_public.reviews.errors.photo_count', ['max' => ReviewPhotos::MAX]);
        } else {
            foreach ($files as $file) {
                $problem = $this->photos->check($file);
                $problem === null ?: $errors['photos'] = (string) __("shop_public.reviews.errors.{$problem}");
            }
        }

        if ($errors !== []) {
            return new EmbedResult(false, (string) __('shop_public.checkout.fix'), errors: $errors, old: $old, status: 422);
        }

        RateLimiter::hit($key, 3600);
        $review = $this->reviews->receive($group, $order, $old['name'], (int) $old['rating'], $old['body'], $files, $this->locales->current());

        return $review === null
            ? new EmbedResult(false, (string) __('shop_public.reviews.already'), old: $old, status: 422)
            : new EmbedResult(true, (string) __($review->status === Review::APPROVED ? 'shop_public.reviews.thanks_shown' : 'shop_public.reviews.thanks'));
    }
}
