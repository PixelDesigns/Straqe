<style>{!! $css !!}</style>
<div class="shop shop-narrow">
    <h1>{{ __('shop_public.withdrawal.title') }}</h1>
    @if ($done)
        <p class="shop-thanks" role="status">{{ __('shop_public.withdrawal.done') }}</p>
    @else
        <p>{!! \App\Content\Views\ModuleText::mark('message', __('shop_public.withdrawal.intro')) !!}</p>
        @if ($excluded !== [])
            <p class="shop-note">{{ __('shop_public.withdrawal.excluded', ['names' => implode(', ', $excluded)]) }}</p>
        @endif
        @if ($failed || $errors !== [])
            <p class="shop-error" role="alert">{{ $failed ?? __('shop_public.checkout.fix') }}</p>
        @endif
        <form action="{{ $action }}" method="post" novalidate>
            <div class="shop-fields">
                @include('shop.field', ['name' => 'name', 'autocomplete' => 'name', 'max' => 100])
                @include('shop.field', ['name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'max' => 254])
                @include('shop.field', ['name' => 'order_number', 'autocomplete' => 'off', 'max' => 40])
                <label class="shop-field"><span class="b-form-label">{{ __('shop_public.withdrawal.what') }} <span class="shop-vat">({{ __('shop_public.checkout.optional') }})</span></span><textarea class="b-form-input" name="what" rows="3" maxlength="2000">{{ $typed['what'] ?? '' }}</textarea></label>
            </div>
            <p>{{ __('shop_public.withdrawal.declare') }}</p>
            <button class="b-button" type="submit">{{ __('shop_public.withdrawal.confirm') }}</button>
        </form>
    @endif
</div>
