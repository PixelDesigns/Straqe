<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop.reviews.mail.text', ['name' => $review->name, 'product' => $product, 'rating' => $review->rating])) !!}

@if ($review->body)
{!! \App\Core\Mail\PlainText::html($review->body) !!}
@endif

{{ __($waits ? 'shop.reviews.mail.waits' : 'shop.reviews.mail.shown') }}

<x-mail::button :url="$link">
{{ __('shop.mail.open') }}
</x-mail::button>
</x-mail::message>
