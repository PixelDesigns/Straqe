<style>{!! $css !!}</style>
<div class="shop">
    <h1>{{ __('shop_public.cart.title') }}</h1>
    @foreach ($notes as $note)
        <p class="shop-note" role="status">{{ $note }}</p>
    @endforeach
    @if ($basket->lines === [])
        <p>{!! \App\Content\Views\ModuleText::mark('message', __('shop_public.cart.empty')) !!}</p>
        <p><a class="shop-button b-button" href="{{ $continue }}">{{ __('shop_public.cart.continue') }}</a></p>
    @else
        <form action="{{ $link('kosar') }}" method="post">
            {{-- Enter in a field: this one, not the first line's "Törlés". --}}
            <button class="shop-default" type="submit" name="apply_coupon" value="1" tabindex="-1" aria-hidden="true"></button>
            <table class="shop-lines shop-cart">
                <thead><tr><th></th><th>{{ __('shop_public.cart.item') }}</th><th>{{ __('shop_public.cart.unit') }}</th><th>{{ __('shop_public.cart.quantity') }}</th><th>{{ __('shop_public.cart.sum') }}</th></tr></thead>
                <tbody>
                    @foreach ($basket->lines as $line)
                        <tr>
                            <td>@if ($picture = $pictures[$line->media ?? ''] ?? null)<img src="{{ $picture['url'] }}" @if ($picture['srcset'] !== '') srcset="{{ $picture['srcset'] }}" sizes="4rem" @endif alt="">@endif</td>
                            <td class="shop-name"><a href="{{ $line->url }}">{{ $line->name }}</a>@if ($line->variant !== '')<span class="shop-variant">{{ $line->variant }}</span>@endif @include('shop.custom', ['custom' => $line->custom])</td>
                            <td class="shop-unit" data-label="{{ __('shop_public.cart.unit') }}">{{ $price($line->unitGross) }}</td>
                            <td class="shop-quantity">
                                <input class="b-form-input" type="number" name="quantities[{{ $line->key }}]" value="{{ $line->quantity }}" min="0" max="{{ $line->most ?? 999 }}" aria-label="{{ __('shop_public.cart.quantity') }}: {{ $line->name }} {{ $line->variant }}">
                                <button class="shop-link" type="submit" name="remove" value="{{ $line->key }}" formnovalidate aria-label="{{ __('shop_public.cart.remove') }}: {{ $line->name }} {{ $line->variant }}">{{ __('shop_public.cart.remove') }}</button>
                            </td>
                            <td data-label="{{ __('shop_public.cart.sum') }}">{{ $price($line->gross) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($coupons)
                <div class="shop-coupon">
                    @if ($coupon !== null)
                        <p>
                            <span>{{ __('shop_public.coupon.applied', ['code' => $coupon]) }}@if ($discount?->freeShipping) ({{ __('shop_public.coupon.free_shipping') }})@elseif ($discount !== null) (−{{ $price($discount->gross()) }})@endif</span>
                            <button class="shop-link" type="submit" name="remove_coupon" value="1" formnovalidate>{{ __('shop_public.coupon.remove') }}</button>
                        </p>
                    @else
                        <label for="shop-coupon">{{ __('shop_public.coupon.label') }}</label>
                        <span class="shop-coupon-row">
                            <input class="b-form-input" id="shop-coupon" type="text" name="coupon" maxlength="40" autocomplete="off" @if ($couponError) aria-invalid="true" aria-describedby="shop-coupon-error" @endif>
                            <button class="shop-quiet" type="submit" name="apply_coupon" value="1" formnovalidate>{{ __('shop_public.coupon.apply') }}</button>
                        </span>
                        @if ($couponError)
                            <span id="shop-coupon-error" class="shop-error" role="alert">{{ $couponError }}</span>
                        @endif
                    @endif
                </div>
            @endif
            <div class="shop-buttons">
                <span class="shop-total">{{ __('shop_public.cart.total') }}: {{ $price($basket->gross() - ($discount?->gross() ?? 0)) }}</span>
                <span class="shop-vat">{{ __($basket->needsShipping ? 'shop_public.cart.plus_shipping' : 'shop_public.cart.with_vat') }}</span>
            </div>
            <div class="shop-buttons">
                <button class="shop-quiet" type="submit">{{ __('shop_public.cart.update') }}</button>
                <button class="b-button" type="submit" name="checkout" value="1">{!! \App\Content\Views\ModuleText::mark('button', __('shop_public.cart.checkout')) !!}</button>
            </div>
        </form>
    @endif
    <p class="shop-vat" style="margin-top:2rem">{!! $withdrawal !!}</p>
</div>
