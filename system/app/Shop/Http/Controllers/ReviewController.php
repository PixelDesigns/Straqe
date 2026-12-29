<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Core\Models\User;
use App\Shop\Products\ProductService;
use App\Shop\Reviews\Review;
use App\Shop\Reviews\ReviewPages;
use App\Shop\Reviews\ReviewPhoto;
use App\Shop\Reviews\ReviewService;
use App\Shop\Reviews\ReviewSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final readonly class ReviewController
{
    private const array STATUSES = [Review::PENDING, Review::APPROVED, Review::SPAM];

    public function __construct(private ReviewService $reviews) {}

    public function index(Request $request, ReviewSettings $settings, PublicUrls $urls): Response
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : Review::PENDING;
        $page = Review::query()->with(['order:id,number', 'photos'])->where('status', $status)->latest('created_at')->latest('id')->paginate(30)->withQueryString();
        $products = Entry::query()->where('type', ProductService::TYPE)->whereIn('translation_group', $page->getCollection()->pluck('product_group')->unique()->all())->get()->groupBy('translation_group');

        return Inertia::render('shop/Reviews', [
            'enabled' => $settings->isEnabled(),
            'status' => $status,
            'counts' => (object) Review::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'reviews' => $page->through(function (Review $review) use ($products, $urls): array {
                $found = $products->get($review->product_group);
                $product = $found?->firstWhere('locale', $review->locale) ?? $found?->first();

                return [
                    'id' => $review->id,
                    'name' => $review->name,
                    'rating' => $review->rating,
                    'body' => $review->body,
                    'reply' => $review->reply,
                    'status' => $review->status,
                    'verified' => $review->verified,
                    'order' => $review->order === null ? null : ['id' => $review->order->id, 'number' => $review->order->number],
                    'created_at' => $review->created_at->toIso8601String(),
                    'product' => $product === null ? null : ['title' => $product->title, 'url' => $urls->entry($product)],
                    'photos' => $review->photos->map(fn (ReviewPhoto $photo): array => [
                        'url' => route('shop.reviews.photo', $photo->id, absolute: false),
                        'small' => route('shop.reviews.photo', ['photo' => $photo->id, 'small' => 1], absolute: false),
                    ])->all(),
                ];
            }),
        ]);
    }

    public function status(Request $request, Review $review): RedirectResponse
    {
        $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);
        $status = $request->string('status')->toString();
        $this->reviews->setStatus($review, $status, $this->user($request));

        return $this->done($status);
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        $request->validate(['reply' => ['present', 'nullable', 'string', 'max:3000']]);
        $this->reviews->reply($review, trim(str_replace("\r\n", "\n", $request->string('reply')->toString())), $this->user($request));

        return $this->done('replied');
    }

    public function destroy(Request $request, Review $review): RedirectResponse
    {
        $this->reviews->delete($review, $this->user($request));

        return $this->done('deleted');
    }

    /** Also of one that is not shown yet. */
    public function photo(Request $request, ReviewPhoto $photo): BinaryFileResponse
    {
        return ReviewPages::file($photo, $request->boolean('small'), 'private, max-age=3600') ?? abort(404);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    private function done(string $what): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __("shop.reviews.done.{$what}")]);

        return back();
    }
}
