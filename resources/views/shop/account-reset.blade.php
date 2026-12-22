<style>{!! $css !!}</style>
<div class="shop shop-narrow">
    <h1>{{ __('shop_public.account.titles.reset') }}</h1>
    <form action="{{ $action }}" method="post" class="shop-fields" novalidate>
        @include('shop.account-password', ['name' => 'password', 'autocomplete' => 'new-password'])
        @include('shop.account-password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password'])
        <div class="shop-buttons"><span></span><button class="b-button" type="submit">{{ __('shop_public.account.save_password') }}</button></div>
    </form>
</div>
