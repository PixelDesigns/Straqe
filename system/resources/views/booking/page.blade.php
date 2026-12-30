{{-- The page of one booking (BookingPages::booking). --}}
<style>{!! trim((string) file_get_contents(resource_path('payments/pay.css'))) !!}{!! \App\Booking\BookingMarkup::css('booking-form') !!}</style>
<div class="pay"@if ($measured !== null && $isNew) data-cms-done @endif>
    <h1>{{ $isNew ? __("booking_public.thanks.{$booking->status}") : __('booking_public.page_title') }}</h1>
    <p class="pay-{{ ['confirmed' => 'done', 'completed' => 'done', 'cancelled' => 'error'][$booking->status] ?? 'note' }}" role="status">{{ __("booking_public.states.{$booking->status}") }}</p>
    <dl class="b-bk-details">
        @foreach ($details as $name => $value)
            <div><dt>{{ $name }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
    @if ($dates !== [])
        <h2>{{ __('booking_public.dates') }}</h2>
        <ul>
            @foreach ($dates as $date)
                <li>@if ($date['off'])<s>{{ $date['when'] }}</s>@elseif ($date['url'])<a href="{{ $date['url'] }}">{{ $date['when'] }}</a>@else<b>{{ $date['when'] }}</b>@endif</li>
            @endforeach
        </ul>
    @endif
    @include('payments.state')
    @if ($google)
        <p class="b-bk-links"><a href="{{ $page }}/naptar.ics">{{ __('booking_public.file') }}</a> <a href="{{ $google }}" target="_blank" rel="noopener">{{ __('booking_public.google') }}</a></p>
    @endif
    @if ($canChange)
        <div class="b-bk-links">
            @if ($canMove)<a href="{{ $page }}/modosit">{{ __('booking_public.move') }}</a>@endif
            <details>
                <summary>{{ __('booking_public.cancel') }}</summary>
                <form action="{{ $page }}" method="post">
                    <p>{{ __($booking->paid > 0 ? 'booking_public.cancel_paid' : 'booking_public.cancel_sure') }}</p>
                    <button class="b-button" type="submit" name="do" value="cancel">{{ __('booking_public.cancel_button') }}</button>
                </form>
            </details>
        </div>
        @if ($cancelHours > 0 && $booking->starts_at)<p class="pay-small">{{ __('booking_public.cancel_until', ['count' => $cancelHours]) }}</p>@endif
    @elseif (in_array($booking->status, ['pending', 'confirmed'], true) && $booking->starts_at?->isFuture())
        <p class="pay-small">{{ __('booking_public.cancel_late') }}</p>
    @endif
    @if ($booking->status === 'cancelled')<p><a class="b-button" href="{{ $again }}">{{ __('booking_public.again') }}</a></p>@endif
</div>
@if ($measured !== null)
    {{-- For the measuring codes, if the visitor agreed to them (rendering/partials/measure-frame). --}}
    <script type="application/json" data-cms-measure>{!! json_encode($measured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
