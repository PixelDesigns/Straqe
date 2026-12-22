<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop_public.mail.hello', ['name' => $withdrawal->name])) !!}

{{ __('shop_public.withdrawal.mail.text') }}

<x-mail::panel>
{!! \App\Core\Mail\PlainText::inline(__('shop_public.withdrawal.statement', ['number' => $withdrawal->order_number])) !!}

@if ($withdrawal->what)
{{ __('shop_public.withdrawal.what') }}: {!! \App\Core\Mail\PlainText::html($withdrawal->what) !!}
@endif

{{ __('shop_public.fields.name') }}: {!! \App\Core\Mail\PlainText::inline($withdrawal->name) !!}<br>
{{ __('shop_public.fields.email') }}: {!! \App\Core\Mail\PlainText::inline($withdrawal->email) !!}<br>
{{ __('shop_public.withdrawal.mail.time') }}: {{ $time }}
</x-mail::panel>

{{ __('shop_public.withdrawal.mail.next') }}
</x-mail::message>
