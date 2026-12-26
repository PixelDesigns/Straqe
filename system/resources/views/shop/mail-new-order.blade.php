<x-mail::message>
{{ __('shop.mail.text', ['number' => $order->number]) }}

**{!! \App\Core\Mail\PlainText::inline($order->name) !!}** ({!! \App\Core\Mail\PlainText::inline($order->email) !!}, {!! \App\Core\Mail\PlainText::inline((string) $order->phone) !!})

{!! \App\Core\Mail\PlainText::inline(trim("{$order->shipping_name}, {$order->payment_name}", ', ')) !!}

@include('shop.mail-lines')

@if ($order->note)
{!! \App\Core\Mail\PlainText::html($order->note) !!}
@endif

<x-mail::button :url="$link">
{{ __('shop.mail.open') }}
</x-mail::button>
</x-mail::message>
