<x-mail::table>
| {{ __('shop_public.cart.item') }} | {{ __('shop_public.cart.sum') }} |
|:--|--:|
@foreach ($order->lines as $line)
| {!! ($line->kind === 'item' ? $line->quantity.' × ' : '').\App\Core\Mail\PlainText::inline(trim($line->name.($line->variant === '' ? '' : " ({$line->variant})"))) !!} | {{ ($line->sign() < 0 ? '−' : '').$order->price($line->line_gross) }} |
@endforeach
| **{{ __('shop_public.summary.total') }}** | **{{ $order->price($order->total_gross) }}** |
</x-mail::table>
