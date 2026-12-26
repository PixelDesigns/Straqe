{{-- The site accepts or declines a booking from its letter (BookingPages::decide). --}}
<style>{!! trim((string) file_get_contents(resource_path('payments/pay.css'))) !!}{!! \App\Booking\BookingMarkup::css('booking-form') !!}</style>
<div class="pay">
    <h1>{{ __('booking_public.decide_title') }}</h1>
    @if ($error !== '')<p class="pay-error" role="alert">{{ $error }}</p>@endif
    @if ($booking->status !== 'pending')<p class="pay-note" role="status">{{ __("booking_public.states.{$booking->status}") }}</p>@endif
    <dl class="b-bk-details">
        @foreach ($details as $name => $value)
            <div><dt>{{ $name }}</dt><dd class="pay-pre">{{ $value }}</dd></div>
        @endforeach
    </dl>
    @if ($booking->status === 'pending')
        <form method="post" class="b-bk-form">
            <div class="b-bk-field"><label class="b-form-label" for="bk-message">{{ __('booking_public.decide_message') }}</label><textarea class="b-form-input" id="bk-message" name="message" rows="3" maxlength="1000"></textarea></div>
            <div class="b-bk-links">
                <button class="b-button" type="submit" name="do" value="accept">{{ __('booking_public.accept') }}</button>
                <button class="b-bk-turn" type="submit" name="do" value="decline">{{ __('booking_public.decline') }}</button>
            </div>
        </form>
    @endif
</div>
