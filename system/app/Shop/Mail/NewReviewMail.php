<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Core\Mail\QueuedMail;
use App\Shop\Products\ProductService;
use App\Shop\Reviews\Review;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the shop: somebody reviewed a product. */
class NewReviewMail extends QueuedMail
{
    public function __construct(public string $reviewId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop.reviews.mail.subject', ['product' => $this->product()]));
    }

    public function content(): Content
    {
        $review = $this->review();

        return new Content(markdown: 'shop.mail-new-review', with: [
            'review' => $review,
            'product' => $this->product(),
            'waits' => $review->status === Review::PENDING,
            'link' => route('shop.reviews.index', ['status' => $review->status]),
        ]);
    }

    private function product(): string
    {
        return ProductService::titleOf($this->review()->product_group) ?? '–';
    }

    private function review(): Review
    {
        return Review::query()->findOrFail($this->reviewId);
    }
}
