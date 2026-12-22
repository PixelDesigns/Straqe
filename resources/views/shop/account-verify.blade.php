<style>{!! $css !!}</style>
<div class="shop shop-narrow">
    <h1>{{ __('shop_public.account.titles.verify') }}</h1>
    <p class="shop-intro">{{ __('shop_public.account.verify_intro') }}</p>
    @if ($error)
        <p class="shop-error" role="alert">{{ $error }}</p>
    @endif
    <form action="{{ $action }}" method="post" class="shop-fields">
        @include('shop.account-password', ['name' => 'password', 'autocomplete' => 'current-password', 'errors' => []])
        <div class="shop-buttons"><span></span><button class="b-button" type="submit">{{ __('shop_public.account.verify_button') }}</button></div>
    </form>
</div>
