{{-- Another time for a booking (BookingPages::move). --}}
<style>{!! \App\Booking\BookingMarkup::css('booking-form') !!}</style>
<div class="b-bk-page">
    <h1>{{ __('booking_public.move_title') }}</h1>
    <p>{{ __('booking_public.move_now', ['when' => $now]) }}</p>
    @if ($error !== '')<p class="b-bk-error" role="alert">{{ $error }}</p>@endif
    <div class="b-bk-when">
        {!! $calendar !!}
        @if ($day)
            <div class="b-bk-times">
                <h2>{{ \App\Core\Calendar\Moments::day($day) }}</h2>
                @if ($offers === [])
                    <p>{{ __('booking_public.none_left') }}</p>
                @else
                    <form action="{{ $url }}" method="post">
                        <ul role="list">
                            @foreach ($offers as $offer)
                                <li><button class="b-bk-time" type="submit" name="at" value="{{ $offer->start->getTimestamp() }}">{{ \App\Core\Calendar\Moments::time($offer->start) }}</button></li>
                            @endforeach
                        </ul>
                    </form>
                @endif
            </div>
        @endif
    </div>
    <p><a href="{{ $page }}">{{ __('booking_public.back') }}</a></p>
</div>
