<style>{!! $css !!}</style>
<div class="shop shop-narrow">
    <h1>{{ __('shop_public.account.titles.register') }}</h1>
    <p>{{ __('shop_public.account.register_intro') }}</p>
    @if ($errors !== [])
        <p class="shop-error" role="alert">{{ __('shop_public.checkout.fix') }}</p>
    @endif
    <form action="{{ $link('regisztracio') }}" method="post" class="shop-fields" novalidate>
        @include('shop.field', ['name' => 'name', 'autocomplete' => 'name', 'max' => 100])
        @include('shop.field', ['name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'max' => 254])
        @include('shop.account-password', ['name' => 'password', 'autocomplete' => 'new-password'])
        @include('shop.account-password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password'])
        @foreach ($choices as $name => $label)
            <label class="shop-check"><input type="checkbox" name="choice_{{ $name }}" value="1" @checked(isset($ticked[$name]))> <span>{{ $label }}</span></label>
        @endforeach
        {{-- The account is a service asked for: its data needs telling, not consent (GDPR 6. (1) b). --}}
        <p class="shop-vat">{{ __('shop_public.account.privacy_note') }}@if ($privacy) <a href="{{ $privacy }}" target="_blank" rel="noopener">{{ __('shop_public.checkout.privacy') }}</a>@endif</p>
        <div class="shop-buttons">
            <a href="{{ $link('belepes') }}">{{ __('shop_public.account.titles.login') }}</a>
            <button class="b-button" type="submit">{{ __('shop_public.account.register') }}</button>
        </div>
    </form>
</div>
