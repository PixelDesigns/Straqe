<x-mail::message>
{{ $text }}

<x-mail::button :url="$link">
{{ __('shop.mail.open') }}
</x-mail::button>
</x-mail::message>
