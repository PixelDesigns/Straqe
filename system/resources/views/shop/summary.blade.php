<style>{!! $css !!}</style>
<div class="shop">
    <h1>{{ __('shop_public.summary.title') }}</h1>
    <p class="shop-intro">{!! \App\Content\Views\ModuleText::mark('message', '') !!}</p>
    @if ($error)
        <p class="shop-error" role="alert">{{ $error }}</p>
    @endif
    @foreach ($notes as $note)
        <p class="shop-note" role="status">{{ $note }}</p>
    @endforeach
    <div class="shop-cols">
        <div>
            @include('shop.lines', [
                'lines' => array_map(fn ($line) => ['kind' => $line->kind, 'quantity' => $line->quantity, 'name' => $line->name, 'variant' => $line->variant, 'gross' => ($line->sign() < 0 ? '−' : '').$price($line->gross), 'custom' => $line->custom], $quote->lines()),
                'total' => $price($quote->gross()),
                'vat' => array_map($price, $vat),
            ])
            @foreach ($about as $text)
                <p class="shop-note" style="margin-top:1rem">{{ $text }}</p>
            @endforeach
            @if (app(\App\Core\Leads\LeadSources::class)->enabled())
                {{-- This page carries no measuring code, so the script that sends the lead source is not here either: this one only passes on what the visitor's browser kept with marketing consent (D-123). --}}
                <script>(function(){function ok(){try{var m=document.cookie.match(/(?:^|; )cms_consent=([^;]+)/);return !!(m&&JSON.parse(decodeURIComponent(m[1])).m)}catch(e){return false}}document.addEventListener('submit',function(e){var f=e.target;if(!f.matches||!f.matches('[data-cms-lead]')||!ok())return;var s={};try{s=JSON.parse(sessionStorage.getItem('cms_lead')||'{}')}catch(x){}if(!s.gclid){try{var g=JSON.parse(localStorage.getItem('cms_gclid')||'null');if(g&&Date.now()-g.t<7776e6)s.gclid=g.v}catch(x){}}if(!Object.keys(s).length)return;var i=f.querySelector('input[name=cms_lead]');if(!i){i=document.createElement('input');i.type='hidden';i.name='cms_lead';f.appendChild(i)}i.value=JSON.stringify(s)},true)})()</script>
            @endif
            <form action="{{ $link('penztar/osszegzes') }}" method="post" data-cms-lead>
                <input type="hidden" name="total" value="{{ $quote->gross() }}">
                <p class="shop-vat" style="margin-top:1.5rem">{{ __('shop_public.withdrawal.right') }} {!! $withdrawal !!}</p>
                @if ($excluded = array_filter($quote->basket->lines, fn ($line) => $line->noWithdrawal))
                    <p class="shop-vat">{{ __('shop_public.withdrawal.not_for', ['names' => implode(', ', array_map(fn ($line) => trim($line->name.' '.$line->variant), $excluded))]) }}</p>
                @endif
                <p><label class="shop-check"><input type="checkbox" name="accept" value="1" required> <span>{{ __('shop_public.summary.accept') }}</span></label></p>
                @if ($quote->basket->hasDownloads())
                    <p><label class="shop-check"><input type="checkbox" name="waiver" value="1" required> <span>{{ __('shop_public.summary.waiver') }}</span></label></p>
                @endif
                @foreach ($consents as $name => $label)
                    <p><label class="shop-check"><input type="checkbox" name="agree[]" value="{{ $name }}"> <span>{{ $label }}</span></label></p>
                @endforeach
                @if ($terms || $privacy)
                    <p class="shop-vat">
                        @if ($terms)<a href="{{ $terms }}" target="_blank" rel="noopener">{{ __('shop_public.summary.terms') }}</a>@endif
                        @if ($terms && $privacy) · @endif
                        @if ($privacy)<a href="{{ $privacy }}" target="_blank" rel="noopener">{{ __('shop_public.checkout.privacy') }}</a>@endif
                    </p>
                @endif
                @if ($statement !== '')
                    <p class="shop-vat shop-pre">{{ $statement }}</p>
                @endif
                <div class="shop-buttons">
                    <a href="{{ $link('penztar') }}">{{ __('shop_public.summary.back') }}</a>
                    <button class="b-button" type="submit">{{ __('shop_public.summary.order') }}</button>
                </div>
            </form>
        </div>
        <aside class="shop-box">
            <h2>{{ __('shop_public.checkout.contact') }}</h2>
            <p>{{ $typed['name'] }}<br>{{ $typed['email'] }}<br>{{ $typed['phone'] }}</p>
            <h2>{{ __('shop_public.checkout.billing') }}</h2>
            <p>@if ($typed['company']){{ $typed['company'] }} ({{ $typed['tax_number'] }})<br>@endif{{ $typed['zip'] }} {{ $typed['city'] }}<br>{{ $typed['address'] }}@if ($foreign)<br>{{ $countries[$typed['country']] ?? '' }}@endif</p>
            @if ($quote->shipping)
                <h2>{{ __('shop_public.checkout.shipping') }}</h2>
                <p>{{ $quote->shipping->name }}@if (is_array($typed['point'] ?? null))<br>{{ $typed['point']['name'] }}<br>{{ $typed['point']['zip'] }} {{ $typed['point']['city'] }}, {{ $typed['point']['address'] }}@endif @if ($quote->shipping->kind === 'delivery' && $typed['other_address'])<br>{{ $typed['shipping_name'] }}<br>{{ $typed['shipping_zip'] }} {{ $typed['shipping_city'] }}<br>{{ $typed['shipping_address'] }}@if ($foreign)<br>{{ $countries[$typed['shipping_country']] ?? '' }}@endif @endif</p>
            @endif
            <h2>{{ __('shop_public.checkout.payment') }}</h2>
            <p>{{ $quote->payment->name }}</p>
            @if ($typed['note'] !== '')
                <h2>{{ __('shop_public.fields.note') }}</h2>
                <p class="shop-pre">{{ $typed['note'] }}</p>
            @endif
        </aside>
    </div>
</div>
