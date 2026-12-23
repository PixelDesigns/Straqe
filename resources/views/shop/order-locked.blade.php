<style>{!! $css !!}</style>
<div class="shop shop-narrow">
    <h1>{{ __('shop_public.order.title', ['number' => $order->number]) }}</h1>
    <p>{{ __('shop_public.order.status') }}: <strong>{{ __('shop_public.order.statuses.'.$order->status) }}</strong> · {{ $order->created_at->format('Y.m.d.') }}</p>
    @if ($sent)
        <p class="shop-thanks" role="status">{{ __('shop_public.order.link.sent') }}</p>
    @else
        <p class="shop-note">{{ __('shop_public.order.link.locked', ['days' => $days]) }}</p>
        <form action="{{ $openUrl }}" method="post">
            <button class="b-button shop-button" type="submit">{{ __('shop_public.order.link.ask') }}</button>
        </form>
        @if ($account)
            <p class="shop-vat" style="margin-top:1rem"><a href="{{ $account }}">{{ __('shop_public.order.link.account') }}</a></p>
        @endif
    @endif
</div>
