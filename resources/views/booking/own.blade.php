{{-- A customer's own bookings (BookingPages::own). --}}
@if ($state === 'list')
    @if ($bookings === [])
        <p>{{ __('booking_public.own_none') }}</p>
    @else
        <ul class="b-bk-list" role="list">
            @foreach ($bookings as $booking)
                <li><a class="b-bk-item" href="{{ $booking['url'] }}"><b>{{ $booking['name'] }}</b><span>{{ $booking['when'] }}</span><small>{{ __("booking_public.states.{$booking['status']}") }}</small></a></li>
            @endforeach
        </ul>
    @endif
@elseif ($state === 'ask')
    <p>{{ __('booking_public.own_text') }}</p>
    <form class="b-bk-form" action="{{ $url }}" method="post">
        <div class="b-bk-field"><label class="b-form-label" for="bk-email">{{ __('booking_public.fields.email') }}</label><input class="b-form-input" type="email" id="bk-email" name="email" autocomplete="email" maxlength="190" required></div>
        <button class="b-button" type="submit">{{ __('booking_public.own_button') }}</button>
    </form>
@else
    <p role="status">{{ __("booking_public.own_{$state}") }}</p>
@endif
