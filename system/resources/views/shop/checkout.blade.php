<style>{!! $css !!}</style>
<div class="shop">
    <h1>{{ __('shop_public.checkout.title') }}</h1>
    <p class="shop-intro">{!! \App\Content\Views\ModuleText::mark('message', '') !!}</p>
    @foreach ($notes as $note)
        <p class="shop-note" role="status">{{ $note }}</p>
    @endforeach
    @if (! $ready)
        <p class="shop-error" role="alert">{{ __($heavy ? 'shop_public.checkout.too_heavy' : 'shop_public.checkout.not_ready') }}</p>
    @else
    @if ($errors !== [])
        <p class="shop-error" role="alert">{{ __('shop_public.checkout.fix') }}</p>
    @endif
    <div class="shop-cols">
        <form action="{{ $link('penztar') }}" method="post" novalidate data-cms-checkout data-language="{{ app()->getLocale() }}" data-home="{{ $home }}" @if ($packeta !== '') data-packeta="{{ $packeta }}" @endif>
            @if ($customer)
                <p class="shop-vat">{{ __('shop_public.account.logged_in', ['name' => $customer->name]) }}</p>
                @if ($addresses->count() > 1)
                    <p class="shop-vat">{{ __('shop_public.account.saved') }} @foreach ($addresses as $saved)<a href="{{ $link('penztar') }}?cim={{ $saved->id }}">{{ $saved->line() }}</a>@if (! $loop->last) · @endif @endforeach</p>
                @endif
            @else
                <p class="shop-vat">{{ __('shop_public.account.have_account') }} <a href="{{ $account }}">{{ __('shop_public.account.login') }}</a></p>
            @endif
            <fieldset class="shop-fields">
                <legend>{{ __('shop_public.checkout.contact') }}</legend>
                @include('shop.field', ['name' => 'name', 'autocomplete' => 'name', 'max' => 100])
                <div class="shop-half">
                    @include('shop.field', ['name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'max' => 254])
                    @include('shop.field', ['name' => 'phone', 'type' => 'tel', 'autocomplete' => 'tel', 'max' => 40, 'optional' => ! $basket->needsShipping])
                </div>
            </fieldset>
            <fieldset class="shop-fields">
                <legend>{{ __('shop_public.checkout.billing') }}</legend>
                @if (count($countries) > 1)
                    <label class="shop-field"><span class="b-form-label">{{ __('shop_public.fields.country') }}</span><select class="b-form-input" name="country" autocomplete="billing country">@foreach ($countries as $code => $name)<option value="{{ $code }}" @selected(($typed['country'] ?? $home) === $code)>{{ $name }}</option>@endforeach</select></label>
                @endif
                <div class="shop-row">
                    @include('shop.field', ['name' => 'zip', 'autocomplete' => 'billing postal-code', 'max' => 12])
                    @include('shop.field', ['name' => 'city', 'autocomplete' => 'billing address-level2', 'max' => 80])
                </div>
                @include('shop.field', ['name' => 'address', 'autocomplete' => 'billing street-address'])
                <div class="shop-half">
                    @include('shop.field', ['name' => 'company', 'autocomplete' => 'billing organization', 'max' => 150, 'optional' => true])
                    @include('shop.field', ['name' => 'tax_number', 'autocomplete' => 'off', 'max' => 30, 'optional' => true])
                </div>
            </fieldset>
            @if ($basket->needsShipping)
                <fieldset class="shop-fields">
                    <legend>{{ __('shop_public.checkout.shipping') }}</legend>
                    @foreach ($shipping as $method)
                        <label class="shop-choice" @if ($method->countries !== []) data-countries="{{ implode(' ', $method->countries) }}" @endif @if (in_array($method->kind, \App\Shop\Shipping\PickupPoints::CARRIERS, true)) data-point="{{ $method->kind }}" @endif><input type="radio" name="shipping_method" value="{{ $method->key }}" required @checked(($typed['shipping_method'] ?? (count($shipping) === 1 ? $method->key : '')) === $method->key)><strong>{{ $method->name }}</strong><span>{{ $method->line->gross === 0 ? __('shop_public.checkout.free') : $price($method->line->gross) }}</span>@if ($method->note !== '')<small>{{ $method->note }}</small>@endif @if ($method->countries !== [] && count($countries) > 1)<small>{{ __('shop_public.checkout.only', ['countries' => implode(', ', array_intersect_key($countries, array_flip($method->countries)))]) }}</small>@endif</label>
                    @endforeach
                    @isset($errors['shipping_method'])<p class="shop-error">{{ $errors['shipping_method'] }}</p>@endisset
                    @php($point = is_array($typed['point'] ?? null) ? $typed['point'] : null)
                    <div class="shop-point" data-cms-point data-searched="{{ implode(' ', \App\Shop\Shipping\PickupPoints::SEARCHED) }}" data-search="{{ $link('penztar/csomagpontok') }}" data-texts="{{ json_encode(\Illuminate\Support\Arr::only((array) trans('shop_public.point'), ['pick', 'search_label', 'search', 'searching', 'found', 'none', 'error', 'close'])) }}">
                        <input type="hidden" name="point" value="{{ $point ? $point['carrier'].':'.$point['id'] : '' }}">
                        <p data-cms-point-label role="status">@if ($point){{ $point['name'] }}, {{ $point['zip'] }} {{ $point['city'] }}, {{ $point['address'] }}@endif</p>
                        <button type="button" class="shop-quiet" data-cms-point-pick>{{ __('shop_public.point.pick') }}</button>
                        <noscript><p class="shop-vat">{{ __('shop_public.point.script') }}</p></noscript>
                        @isset($errors['point'])<p class="shop-error" role="alert">{{ $errors['point'] }}</p>@endisset
                    </div>
                    <label class="shop-check"><input type="checkbox" name="other_address" value="1" @checked($typed['other_address'] ?? false)> <span>{{ __('shop_public.checkout.other_address') }}</span></label>
                    <div class="shop-other">
                        @include('shop.field', ['name' => 'shipping_name', 'autocomplete' => 'shipping name', 'max' => 100])
                        @if (count($countries) > 1)
                            <label class="shop-field"><span class="b-form-label">{{ __('shop_public.fields.country') }}</span><select class="b-form-input" name="shipping_country" autocomplete="shipping country">@foreach ($countries as $code => $name)<option value="{{ $code }}" @selected(($typed['shipping_country'] ?? $home) === $code)>{{ $name }}</option>@endforeach</select></label>
                        @endif
                        <div class="shop-row">
                            @include('shop.field', ['name' => 'shipping_zip', 'autocomplete' => 'shipping postal-code', 'max' => 12])
                            @include('shop.field', ['name' => 'shipping_city', 'autocomplete' => 'shipping address-level2', 'max' => 80])
                        </div>
                        @include('shop.field', ['name' => 'shipping_address', 'autocomplete' => 'shipping street-address'])
                    </div>
                </fieldset>
            @endif
            <fieldset class="shop-fields">
                <legend>{{ __('shop_public.checkout.payment') }}</legend>
                @foreach ($payments as $method)
                    <label class="shop-choice"><input type="radio" name="payment_method" value="{{ $method->key }}" required @checked(($typed['payment_method'] ?? (count($payments) === 1 ? $method->key : '')) === $method->key)><strong>{{ $method->name }}</strong><span>{{ $method->line->gross === 0 ? '' : '+ '.$price($method->line->gross) }}</span>@if (\App\Shop\Checkout\Methods::isOnline($method->key) && $method->note !== '')<small>{{ $method->note }}</small>@endif</label>
                @endforeach
                {!! $simplepay !!}
                @isset($errors['payment_method'])<p class="shop-error">{{ $errors['payment_method'] }}</p>@endisset
            </fieldset>
            @if ($reminds)
                <label class="shop-check"><input type="checkbox" name="remind" value="1" @checked($typed['remind'] ?? false)> <span>{{ __('shop_public.reminder.consent') }}</span></label>
            @endif
            <label class="shop-field"><span class="b-form-label">{{ __('shop_public.fields.note') }} <span class="shop-vat">({{ __('shop_public.checkout.optional') }})</span></span><textarea class="b-form-input" name="note" rows="3" maxlength="1000">{{ $typed['note'] ?? '' }}</textarea></label>
            @if ($privacy)
                <p class="shop-vat"><a href="{{ $privacy }}" target="_blank" rel="noopener">{{ __('shop_public.checkout.privacy') }}</a></p>
            @endif
            <div class="shop-buttons">
                <a href="{{ $link('kosar') }}">{{ __('shop_public.checkout.back') }}</a>
                <button class="b-button" type="submit">{!! \App\Content\Views\ModuleText::mark('button', __('shop_public.checkout.next')) !!}</button>
            </div>
        </form>
        <aside class="shop-box">
            <h2>{{ __('shop_public.cart.title') }}</h2>
            <table class="shop-lines"><tbody>
                @foreach ($basket->lines as $line)
                    <tr><td>{{ $line->quantity }} × {{ $line->name }}@if ($line->variant !== '')<span class="shop-variant">{{ $line->variant }}</span>@endif</td><td>{{ $price($line->gross) }}</td></tr>
                @endforeach
                @foreach ($discount?->lines ?? [] as $line)
                    <tr><td>{{ $line->name }}</td><td>−{{ $price($line->gross) }}</td></tr>
                @endforeach
                @if ($discount?->freeShipping)
                    <tr><td colspan="2">{{ __('shop_public.coupon.applied', ['code' => $discount->coupon->code]) }} ({{ __('shop_public.coupon.free_shipping') }})</td></tr>
                @endif
                <tr class="shop-sum"><td>{{ __('shop_public.cart.total') }}</td><td class="shop-total">{{ $price($basket->gross() - ($discount?->gross() ?? 0)) }}</td></tr>
            </tbody></table>
        </aside>
    </div>
    @endif
</div>
