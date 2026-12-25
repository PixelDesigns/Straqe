{{-- What became of the online payment, and the button to pay (again). --}}
@if ($payment?->status === 'paid' && $back === '1' && $order->payment_status === 'paid')
    <p class="shop-thanks" role="status">{{ __('payments_public.paid') }}<br>{{ __('payments_public.id', ['name' => $order->payment_name, 'id' => $payment->transaction_id]) }}</p>
@elseif ($payment?->status === 'authorized' && $order->payment_status === 'pending')
    <p class="shop-thanks" role="status">{{ __('payments_public.authorized') }}<br>{{ __('payments_public.id', ['name' => $order->payment_name, 'id' => $payment->transaction_id ?? $payment->provider_id]) }}</p>
@elseif ($payment?->status === 'processing' && $order->payment_status === 'pending')
    <p class="shop-note" role="status">{{ __('payments_public.processing') }}<br>{{ __('payments_public.id', ['name' => $order->payment_name, 'id' => $payment->transaction_id ?? $payment->provider_id]) }}</p>
@endif
@if ($canPay)
    <div class="shop-box" style="margin-bottom:1.5rem">
        @if ($back === 'hiba')
            <p class="shop-error" role="alert">{{ __('shop_public.pay.error') }}</p>
        @elseif ($payment?->status === 'failed')
            <p class="shop-error shop-pre" role="alert">{{ __('payments_public.failed', ['id' => $payment->transaction_id ?? $payment->provider_id, 'name' => $order->payment_name]) }}</p>
        @elseif ($payment?->status === 'cancelled')
            <p class="shop-note" role="status">{{ __('payments_public.cancelled') }}</p>
        @elseif ($payment?->status === 'expired' && $payment->provider_id !== null)
            <p class="shop-note" role="status">{{ __('payments_public.expired') }}</p>
        @elseif ($back === '1')
            <p class="shop-note" role="status">{{ __('payments_public.unfinished') }}</p>
        @endif
        <p>{{ __('shop_public.pay.waiting', ['total' => $order->price($order->total_gross), 'hours' => \App\Core\Payments\Payments::KEPT_HOURS]) }}</p>
        <form action="{{ $payUrl }}" method="post"><button class="b-button" type="submit">{{ __('payments_public.button') }}</button></form>
        <p class="shop-vat shop-pre" style="margin:1rem 0 0">{{ $statement }}</p>
    </div>
@endif
