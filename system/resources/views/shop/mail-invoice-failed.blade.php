<x-mail::message>
{{ $text }}

{!! \App\Core\Mail\PlainText::inline($error) !!}

<x-mail::button :url="$link">
{{ __('shop.mail.open') }}
</x-mail::button>
</x-mail::message>
