<table class="shop-lines">
    <tbody>
        @foreach ($lines as $line)
            <tr><td>@if ($line['kind'] === 'item'){{ $line['quantity'] }} × @endif{{ $line['name'] }}@if ($line['variant'] !== '')<span class="shop-variant">{{ $line['variant'] }}</span>@endif @include('shop.custom', ['custom' => $line['custom'] ?? []])</td><td>{{ $line['gross'] }}</td></tr>
        @endforeach
        <tr class="shop-sum"><td>{{ __('shop_public.summary.total') }}</td><td class="shop-total">{{ $total }}</td></tr>
        @foreach ($vat as $name => $amount)
            <tr class="shop-sum shop-vat"><td>{{ __('shop_public.summary.vat', ['rate' => $name]) }}</td><td>{{ $amount }}</td></tr>
        @endforeach
    </tbody>
</table>
