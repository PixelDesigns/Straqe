<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop_public.mail.hello', ['name' => $name])) !!}

{{ __("shop_public.account.mail.{$kind}.text") }}

@if ($url)
<x-mail::button :url="$url">
{{ __("shop_public.account.mail.{$kind}.button") }}
</x-mail::button>

{{ __("shop_public.account.mail.{$kind}.after") }}
@endif
</x-mail::message>
