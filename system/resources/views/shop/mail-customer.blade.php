<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop_public.mail.hello', ['name' => $name])) !!}

{{ __("shop_public.account.mail.{$kind}.text") }}

@if ($link)
<x-mail::button :url="$link">
{{ __("shop_public.account.mail.{$kind}.button") }}
</x-mail::button>

{{ __("shop_public.account.mail.{$kind}.after") }}
@endif
</x-mail::message>
