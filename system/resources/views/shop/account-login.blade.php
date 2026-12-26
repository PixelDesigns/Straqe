<style>{!! $css !!}</style>
<div class="shop shop-narrow">
    <h1>{{ __('shop_public.account.titles.login') }}</h1>
    <p class="shop-intro">{!! \App\Content\Views\ModuleText::mark('message', '') !!}</p>
    @if (in_array($done, ['regisztracio', 'jelszo', 'lejart', 'torolve'], true))
        <p class="{{ $done === 'lejart' ? 'shop-note' : 'shop-thanks' }}" role="status">{{ __("shop_public.account.done.{$done}") }}</p>
    @endif
    @if ($error)
        <p class="shop-error" role="alert">{{ $error }}</p>
    @endif
    <form action="{{ $link('belepes') }}" method="post" class="shop-fields">
        @include('shop.field', ['name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'max' => 254, 'typed' => ['email' => $email], 'errors' => []])
        @include('shop.account-password', ['name' => 'password', 'autocomplete' => 'current-password', 'errors' => []])
        <div class="shop-buttons">
            <a href="{{ $link('jelszo') }}">{{ __('shop_public.account.forgot') }}</a>
            <button class="b-button" type="submit">{{ __('shop_public.account.login') }}</button>
        </div>
    </form>
    <p class="shop-box" style="margin-top:2rem">{{ __('shop_public.account.no_account') }} <a href="{{ $link('regisztracio') }}">{{ __('shop_public.account.titles.register') }}</a></p>
</div>
