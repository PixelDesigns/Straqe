<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Content\Events\PublicContentChanged;
use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Mail\NewReviewMail;
use App\Shop\Orders\Order;
use App\Shop\ShopSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Every change of a review goes through here: the stored pages are cleared when visitors would see it. */
final readonly class ReviewService
{
    public const int SPAM_DAYS = 30;

    public function __construct(private ReviewSettings $settings, private ReviewPhotos $photos, private Ratings $ratings, private ShopSettings $shop, private Settings $site, private ActivityLogger $log) {}

    /**
     * @param  Order|null  $order  it was bought with: a verified review
     * @param  list<UploadedFile>  $files  already checked
     * @return Review|null null: this order has one of the product already
     */
    public function receive(string $group, ?Order $order, string $name, int $rating, string $body, array $files, string $locale): ?Review
    {
        $shown = $order !== null && $this->settings->publishesVerified();

        $review = DB::transaction(function () use ($group, $order, $name, $rating, $body, $locale, $shown): ?Review {
            $review = new Review;
            $review->forceFill(['id' => $review->newUniqueId(), 'product_group' => $group, 'order_id' => $order?->id, 'verified' => $order !== null, 'name' => $name, 'email' => $order === null ? null : mb_strtolower($order->email),
                'rating' => $rating, 'body' => $body === '' ? null : $body, 'status' => $shown ? Review::APPROVED : Review::PENDING, 'locale' => $locale, 'created_at' => now(), 'approved_at' => $shown ? now() : null]);

            // Sent twice at the same time: the unique key lets one in.
            return Review::query()->insertOrIgnore($review->getAttributes()) === 1 ? Review::query()->find($review->id) : null;
        });

        if ($review === null) {
            return null;
        }

        foreach (array_slice($files, 0, ReviewPhotos::MAX) as $file) {
            $photo = $this->photos->store($file);

            if ($photo !== null) {
                (new ReviewPhoto)->forceFill([...$photo, 'review_id' => $review->id])->save();
            }
        }

        $shown ? $this->changed() : null;
        $to = $this->shop->notify() ?: $this->site->string('mail.from_address');

        if ($to !== '') {
            Mail::to($to)->locale(app(AdminLanguage::class)->ofAddress($to))->queue(new NewReviewMail($review->id));
        }

        return $review;
    }

    public function setStatus(Review $review, string $status, User $user): void
    {
        $review->forceFill(['status' => $status, 'approved_at' => $status === Review::APPROVED ? ($review->approved_at ?? now()) : $review->approved_at])->save();
        $this->log->log("review.{$status}", $review, ['name' => $review->name], $user);
        $this->changed();
    }

    /** The shop answers under it; an empty text takes the answer away. */
    public function reply(Review $review, string $text, User $user): void
    {
        $review->forceFill(['reply' => $text === '' ? null : $text])->save();
        $this->log->log('review.replied', $review, ['name' => $review->name], $user);
        $this->changed();
    }

    public function delete(Review $review, User $user): void
    {
        $this->forget([$review->id]);
        $this->log->log('review.deleted', null, [], $user);
    }

    /** @param list<string> $ids */
    public function forget(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $count = DB::transaction(function () use ($ids): int {
            $photos = ReviewPhoto::query()->whereIn('review_id', $ids)->get();
            $count = Value::int(Review::query()->whereKey($ids)->delete());
            $this->photos->delete($photos);

            return $count;
        });
        $this->changed();

        return $count;
    }

    /** With the product its reviews go. */
    public function forgetProduct(string $group): void
    {
        /** @var list<string> $ids */
        $ids = Review::query()->where('product_group', $group)->pluck('id')->all();
        $this->forget($ids);
    }

    /** Every night: what was judged spam is not worth keeping. */
    public function forgetSpam(): int
    {
        /** @var list<string> $ids */
        $ids = Review::query()->where('status', Review::SPAM)->where('created_at', '<', now()->subDays(self::SPAM_DAYS))->pluck('id')->all();

        return $this->forget($ids);
    }

    private function changed(): void
    {
        $this->ratings->forget();
        event(new PublicContentChanged);
    }
}
