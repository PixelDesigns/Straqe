<style>{!! $css !!}</style>
<div class="shop shop-narrow">
    <h1>{{ __('shop_public.account.titles.forgot') }}</h1>
    <p>{{ __('shop_public.account.forgot_intro') }}</p>
    <form action="{{ $link('jelszo') }}" method="post" class="shop-fields">
        @include('shop.field', ['name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'max' => 254, 'typed' => [], 'errors' => []])
        <div class="shop-buttons">
            <a href="{{ $link('belepes') }}">{{ __('shop_public.account.titles.login') }}</a>
            <button class="b-button" type="submit">{{ __('shop_public.account.send_link') }}</button>
        </div>
    </form>
</div>
