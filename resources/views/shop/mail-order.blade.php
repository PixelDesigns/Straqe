<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop_public.mail.hello', ['name' => $order->name])) !!}

{{ __("shop_public.mail.{$what}.text", ['number' => $order->number, 'amount' => $amount, 'payment' => $order->payment_name]) }}
@if ($unpaid)

{{ __('shop_public.pay.mail') }}
@endif

@if ($what === 'shipped' && $order->tracking)
@foreach ($parcels as $parcel)
{{ __('shop_public.order.tracking') }}: @if ($parcel['url'] === null)**{!! \App\Core\Mail\PlainText::inline($parcel['code']) !!}**@else[{!! str_starts_with($parcel['code'], 'http') ? __('shop_public.order.follow') : \App\Core\Mail\PlainText::inline($parcel['code']) !!}](<{!! str_replace(['<', '>', '"'], ['%3C', '%3E', '%22'], $parcel['url']) !!}>)@endif

@endforeach
@endif

@foreach ($downloads as $file)
- [{!! \App\Core\Mail\PlainText::inline($file['name']) !!}]({{ $file['url'] }})
@endforeach
@if ($downloads !== [])

{{ __('shop_public.download.limits', ['count' => $downloads[0]['max_count'], 'date' => \Carbon\CarbonImmutable::parse($downloads[0]['expires_at'])->format('Y.m.d.')]) }}

@endif
@include('shop.mail-lines')

@if ($instructions !== '')
**{{ $order->payment_name }}**

{!! \App\Core\Mail\PlainText::html($instructions) !!}

{{ __('shop_public.order.reference', ['number' => $order->number, 'total' => $order->price($order->total_gross)]) }}
@endif

@if (! in_array($what, ['cancelled', 'expired', 'refunded'], true))
{{ __('shop_public.withdrawal.right') }} [{{ __('shop_public.withdrawal.link') }}]({{ $withdrawal }})
@endif

<x-mail::button :url="$link">
{{ __('shop_public.mail.open') }}
</x-mail::button>
</x-mail::message>
