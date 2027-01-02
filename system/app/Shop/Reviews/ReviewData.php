<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Core\Privacy\EmailMatch;
use App\Core\Privacy\PersonalDataSource;
use App\Shop\Products\ProductService;
use Carbon\CarbonInterface;

/** The reviews of the customers; who wrote one without an order gave no address, only a name. */
final readonly class ReviewData implements PersonalDataSource
{
    public function __construct(private ReviewService $reviews) {}

    public function label(): string
    {
        return (string) __('shop.reviews.privacy');
    }

    public function find(string $email): array
    {
        if ($email === '') {
            return [];
        }

        return array_values(EmailMatch::on(Review::query(), $email)->latest('created_at')->get()->map(fn (Review $review): array => [
            'id' => $review->id,
            'title' => ProductService::titleOf($review->product_group) ?? '–',
            'date' => $review->created_at->format('Y-m-d H:i'),
            'fields' => array_filter([
                (string) __('shop_public.reviews.name') => $review->name,
                (string) __('shop_public.fields.email') => (string) $review->email,
                (string) __('shop_public.reviews.rating') => "{$review->rating} / 5",
                (string) __('shop_public.reviews.body') => (string) $review->body,
            ], fn (string $value): bool => $value !== ''),
            'files' => [],
        ])->all());
    }

    public function erase(string $email): int
    {
        if ($email === '') {
            return 0;
        }

        /** @var list<string> $ids */
        $ids = EmailMatch::on(Review::query(), $email)->pluck('id')->all();

        return $this->reviews->forget($ids);
    }

    public function purge(CarbonInterface $before): int
    {
        /** @var list<string> $ids */
        $ids = Review::query()->where('created_at', '<', $before)->pluck('id')->all();

        return $this->reviews->forget($ids);
    }
}
