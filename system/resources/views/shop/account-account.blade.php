<style>{!! $css !!}</style>
<div class="shop">
    <h1>{{ __('shop_public.account.titles.account') }}</h1>
    <nav class="shop-tabs" aria-label="{{ __('shop_public.account.titles.account') }}">
        @foreach (['' => 'orders', 'cimek' => 'addresses', 'adatok' => 'details'] as $path => $name)
            <a href="{{ $link($path) }}" @if ($page === $path) aria-current="page" @endif>{{ __("shop_public.account.tabs.{$name}") }}</a>
        @endforeach
        @foreach ($more as $path => $name)
            <a href="{{ $link($path) }}" @if ($page === $path) aria-current="page" @endif>{{ $name }}</a>
        @endforeach
        <form action="{{ $link('kilepes') }}" method="post"><button type="submit" class="shop-link">{{ __('shop_public.account.logout') }}</button></form>
    </nav>
    @if ($done)
        <p class="shop-thanks" role="status">{{ __("shop_public.account.done.{$done}") }}</p>
    @endif
    @if ($errors !== [])
        <p class="shop-error" role="alert">{{ __('shop_public.checkout.fix') }}</p>
    @endif

    @if ($page === '')
        @if ($orders->isEmpty())
            <p>{{ __('shop_public.account.no_orders') }}</p>
        @else
            <table class="shop-lines">
                <thead><tr><th>{{ __('shop_public.fields.order_number') }}</th><th>{{ __('shop_public.account.date') }}</th><th>{{ __('shop_public.order.status') }}</th><th>{{ __('shop_public.cart.total') }}</th></tr></thead>
                <tbody>
                    @foreach ($orders as $item)
                        <tr><td>@if ($item->anonymized_at === null)<a href="{{ $order($item->token) }}">{{ $item->number }}</a>@else{{ $item->number }}@endif</td><td>{{ $item->created_at->format('Y.m.d.') }}</td><td>{{ __("shop_public.order.statuses.{$item->status}") }}</td><td>{{ $item->price($item->total_gross) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @elseif (isset($more[$page]))
        {!! $content !!}
    @elseif ($page === 'cimek')
        <p>{{ __('shop_public.account.addresses_intro') }}</p>
        @foreach ($addresses as $address)
            <div class="shop-box shop-address">
                <p>{{ $address->line() }}</p>
                <form action="{{ $link('cimek') }}" method="post"><input type="hidden" name="id" value="{{ $address->id }}"><input type="hidden" name="action" value="delete"><button type="submit" class="shop-link" aria-label="{{ __('shop_public.cart.remove') }}: {{ $address->line() }}" data-confirm="{{ __('shop_public.delete_address') }}" onclick="return confirm(this.getAttribute('data-confirm'))">{{ __('shop_public.cart.remove') }}</button></form>
            </div>
        @endforeach
        <form action="{{ $link('cimek') }}" method="post" class="shop-fields shop-narrow" novalidate>
            <h2>{{ __('shop_public.account.new_address') }}</h2>
            @include('shop.field', ['name' => 'name', 'autocomplete' => 'name', 'max' => 100, 'typed' => $typed ?: ['name' => $customer->name]])
            @if (count($countries) > 1)
                <label class="shop-field"><span class="b-form-label">{{ __('shop_public.fields.country') }}</span><select class="b-form-input" name="country" autocomplete="country">@foreach ($countries as $code => $name)<option value="{{ $code }}" @selected(($typed['country'] ?? $home) === $code)>{{ $name }}</option>@endforeach</select></label>
            @endif
            <div class="shop-row">
                @include('shop.field', ['name' => 'zip', 'autocomplete' => 'postal-code', 'max' => 12])
                @include('shop.field', ['name' => 'city', 'autocomplete' => 'address-level2', 'max' => 80])
            </div>
            @include('shop.field', ['name' => 'address', 'autocomplete' => 'street-address'])
            <div class="shop-half">
                @include('shop.field', ['name' => 'company', 'autocomplete' => 'organization', 'max' => 150, 'optional' => true])
                @include('shop.field', ['name' => 'tax_number', 'autocomplete' => 'off', 'max' => 30, 'optional' => true])
            </div>
            <div class="shop-buttons"><span></span><button class="b-button" type="submit">{{ __('shop_public.account.save_address') }}</button></div>
        </form>
    @else
        <div class="shop-cols">
            <div>
                <form action="{{ $link('adatok') }}" method="post" class="shop-fields" novalidate>
                    <h2>{{ __('shop_public.account.tabs.details') }}</h2>
                    <p class="shop-vat">{{ __('shop_public.fields.email') }}: {{ $customer->email }}</p>
                    @include('shop.field', ['name' => 'name', 'autocomplete' => 'name', 'max' => 100, 'typed' => $typed ?: ['name' => $customer->name, 'phone' => $customer->phone]])
                    @include('shop.field', ['name' => 'phone', 'type' => 'tel', 'autocomplete' => 'tel', 'max' => 40, 'optional' => true, 'typed' => $typed ?: ['name' => $customer->name, 'phone' => $customer->phone]])
                    <div class="shop-buttons"><span></span><button class="b-button" type="submit">{{ __('shop_public.account.save') }}</button></div>
                </form>
                <form action="{{ $link('adatok') }}" method="post" class="shop-fields" novalidate>
                    <h2>{{ __('shop_public.account.change_password') }}</h2>
                    <input type="hidden" name="action" value="password">
                    @include('shop.account-password', ['name' => 'current_password', 'autocomplete' => 'current-password'])
                    @include('shop.account-password', ['name' => 'password', 'autocomplete' => 'new-password'])
                    @include('shop.account-password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password'])
                    <div class="shop-buttons"><span></span><button class="b-button" type="submit">{{ __('shop_public.account.save_password') }}</button></div>
                </form>
            </div>
            <aside class="shop-box">
                <h2>{{ __('shop_public.account.download') }}</h2>
                <p class="shop-vat">{{ __('shop_public.account.download_help') }}</p>
                <form action="{{ $link('adatok') }}" method="post" class="shop-fields">
                    <input type="hidden" name="action" value="download">
                    @include('shop.account-password', ['name' => 'download_password', 'autocomplete' => 'current-password'])
                    <button type="submit" class="shop-quiet">{{ __('shop_public.account.download') }}</button>
                </form>
                <h2>{{ __('shop_public.account.delete') }}</h2>
                <p class="shop-vat">{{ __('shop_public.account.delete_help') }}</p>
                <form action="{{ $link('torles') }}" method="post" class="shop-fields">
                    @include('shop.account-password', ['name' => 'password', 'autocomplete' => 'current-password'])
                    <button type="submit" class="shop-quiet">{{ __('shop_public.account.delete') }}</button>
                </form>
            </aside>
        </div>
    @endif
</div>
