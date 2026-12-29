<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop_public.mail.hello', ['name' => $name])) !!}

{{ __('shop_public.reviews.mail.text') }}

@foreach ($products as $product)
- {!! \App\Core\Mail\PlainText::inline($product) !!}
@endforeach

<x-mail::button :url="$link">
{{ __('shop_public.reviews.write') }}
</x-mail::button>

<small>{{ __('shop_public.reviews.mail.why') }}</small>
</x-mail::message>
