<style>{!! $css !!}</style>
<div class="shop"@if ($measured !== null && ($isNew || $back === '1')) data-cms-done @endif>
    <h1>{{ __('shop_public.order.title', ['number' => $order->number]) }}</h1>
    @if ($isNew)
        <p class="shop-thanks" role="status">{!! \App\Content\Views\ModuleText::mark('message', __('shop_public.order.thanks', ['email' => $order->email])) !!}</p>
    @endif
    @include('shop.payment')
    @if ($downloads !== [])
        <div class="shop-box" style="margin-bottom:1.5rem">
            <h2>{{ __('shop_public.download.files') }}</h2>
            <ul class="shop-invoices">
                @foreach ($downloads as $file)
                    <li>@if ($file['usable'])<a href="{{ $file['url'] }}">{{ $file['name'] }}</a>@else{{ $file['name'] }} ({{ __('shop_public.download.used') }})@endif</li>
                @endforeach
            </ul>
            <p class="shop-vat">{{ __('shop_public.download.limits', ['count' => $downloads[0]['max_count'], 'date' => \Carbon\CarbonImmutable::parse($downloads[0]['expires_at'])->format('Y.m.d.')]) }}</p>
        </div>
    @endif
    {!! $more !!}
    <div class="shop-cols">
        <div>
            @include('shop.lines', [
                'lines' => $order->lines->map(fn ($line) => ['kind' => $line->kind, 'quantity' => $line->quantity, 'name' => $line->name, 'variant' => $line->variant, 'gross' => ($line->sign() < 0 ? '−' : '').$order->price($line->line_gross), 'custom' => $line->custom ?? []])->all(),
                'total' => $order->price($order->total_gross),
                'vat' => $order->lines->groupBy('vat_name')->map(fn ($lines) => $lines->sum(fn ($line) => $line->sign() * ($line->line_gross - $line->line_net)))->filter()->map(fn ($amount) => $order->price($amount))->all(),
            ])
            @if ($instructions !== '')
                <div class="shop-box" style="margin-top:1.5rem">
                    <h2>{{ $order->payment_name }}</h2>
                    <p class="shop-pre">{{ $instructions }}</p>
                    <p>{{ __('shop_public.order.reference', ['number' => $order->number, 'total' => $order->price($order->total_gross)]) }}</p>
                </div>
            @endif
        </div>
        <aside class="shop-box">
            <dl>
                <dt>{{ __('shop_public.order.status') }}</dt><dd>{{ __("shop_public.order.statuses.{$order->status}") }}</dd>
                <dt>{{ __('shop_public.checkout.payment') }}</dt><dd>{{ $order->payment_name }} – {{ __("shop_public.order.payments.{$order->payment_status}") }}</dd>
                @if ($order->shipping_name)
                    <dt>{{ __('shop_public.checkout.shipping') }}</dt><dd>{{ $order->shipping_name }}@if ($order->point)<br>{{ $order->point['name'] }}<br>{{ $order->point['zip'] }} {{ $order->point['city'] }}, {{ $order->point['address'] }}@endif @if ($order->shipping)<br>{{ $order->shipping['name'] }}<br>{{ $order->shipping['zip'] }} {{ $order->shipping['city'] }}<br>{{ $order->shipping['address'] }}@if (isset($order->shipping['country']))<br>{{ $countries[$order->shipping['country']] ?? '' }}@endif @endif</dd>
                @endif
                @if ($order->tracking)
                    <dt>{{ __('shop_public.order.tracking') }}</dt><dd>@foreach ($parcels as $parcel)@if (! $loop->first)<br>@endif @if ($parcel['url'] === null){{ $parcel['code'] }}@else<a href="{{ $parcel['url'] }}" target="_blank" rel="noopener noreferrer">{{ str_starts_with($parcel['code'], 'http') ? __('shop_public.order.follow') : $parcel['code'] }}</a>@endif @endforeach</dd>
                @endif
            </dl>
            @if ($invoices !== [])
                <h2 style="margin-top:1.25rem">{{ __('shop_public.invoice.title') }}</h2>
                @if ($invoiceError)
                    <p class="shop-error" role="alert">{{ __('shop_public.invoice.error') }}</p>
                @endif
                <ul class="shop-invoices">
                    @foreach ($invoices as $invoice)
                        <li><a href="{{ $invoice['url'] }}" target="_blank" rel="noopener">{{ __($invoice['storno'] ? 'shop_public.invoice.storno' : 'shop_public.invoice.one', ['number' => $invoice['number']]) }}</a></li>
                    @endforeach
                </ul>
            @endif
            <p style="margin:1.25rem 0 0">{!! $withdrawal !!}</p>
        </aside>
    </div>
</div>
@if ($measured !== null)
    {{-- For the measuring codes, if the visitor agreed to them (rendering/partials/measure-frame). --}}
    <script type="application/json" data-cms-measure>{!! json_encode($measured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
