<x-mail::message>
{!! $text !!}

@if ($message_of_site !== '')
{!! $message_of_site !!}

@endif
@foreach ($details as $name => $value)
**{!! \App\Core\Mail\PlainText::inline($name) !!}:** {!! \App\Core\Mail\PlainText::inline($value) !!}<br>
@endforeach

@foreach ($buttons as $button)
<x-mail::button :url="$button['url']">
{{ $button['text'] }}
</x-mail::button>

@endforeach
@if ($google)
[{{ __('booking_public.google') }}]({{ $google }})
@endif
</x-mail::message>
