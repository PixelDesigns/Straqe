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
        <label class="shop-check"><input type="checkbox" name="accept" value="1" required> <span>{{ __('shop_public.account.accept') }}@if ($privacy) <a href="{{ $privacy }}" target="_blank" rel="noopener">{{ __('shop_public.checkout.privacy') }}</a>@endif</span></label>
        @isset($errors['accept'])<p class="shop-error">{{ $errors['accept'] }}</p>@endisset
        <div class="shop-buttons">
            <a href="{{ $link('belepes') }}">{{ __('shop_public.account.titles.login') }}</a>
            <button class="b-button" type="submit">{{ __('shop_public.account.register') }}</button>
        </div>
    </form>
</div>
