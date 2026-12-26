{{-- What became of a payment, and the button to pay (again): for the forms and the bookings. --}}
@if ($payment !== null && $status === 'paid')
    <p class="pay-done" role="status">{{ __('payments_public.paid') }}<br>{{ __('payments_public.id', ['name' => $method, 'id' => $payment->transaction_id]) }}</p>
@elseif ($status === 'refunded')
    <p class="pay-note" role="status">{{ __('payments_public.refunded') }}</p>
@elseif (in_array($payment?->status, ['authorized', 'processing'], true))
    <p class="pay-{{ $payment->status === 'authorized' ? 'done' : 'note' }}" role="status">{{ __("payments_public.{$payment->status}") }}<br>{{ __('payments_public.id', ['name' => $method, 'id' => $payment->transaction_id ?? $payment->provider_id]) }}</p>
@endif
@if ($canPay)
    @if ($back === 'hiba')
        <p class="pay-error" role="alert">{{ __('payments_public.error') }}</p>
    @elseif ($payment?->status === 'failed')
        <p class="pay-error pay-pre" role="alert">{{ __('payments_public.failed', ['id' => $payment->transaction_id ?? $payment->provider_id, 'name' => $method]) }}</p>
    @elseif ($payment?->status === 'cancelled')
        <p class="pay-note" role="status">{{ __('payments_public.cancelled') }}</p>
    @elseif ($payment?->status === 'expired' && $payment->provider_id !== null)
        <p class="pay-note" role="status">{{ __('payments_public.expired') }}</p>
    @elseif ($back === '1')
        <p class="pay-note" role="status">{{ __('payments_public.unfinished') }}</p>
    @endif
    <p><strong>{{ __('payments_public.due', ['total' => $total]) }}</strong></p>
    @if ($isTest)<p class="pay-note">{{ __('payments_public.test') }}</p>@endif
    <form action="{{ $payUrl }}" method="post"><button class="b-button" type="submit">{{ __('payments_public.button') }}</button></form>
    <p class="pay-small pay-pre">{{ $statement }}</p>
@endif
