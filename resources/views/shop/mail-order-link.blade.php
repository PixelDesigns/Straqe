<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop_public.mail.hello', ['name' => $order->name])) !!}

{{ __('shop_public.order.link.text', ['number' => $order->number, 'hours' => $hours]) }}

<x-mail::button :url="$link">
{{ __('shop_public.order.link.button') }}
</x-mail::button>

{{ __('shop_public.order.link.not_you') }}
</x-mail::message>
