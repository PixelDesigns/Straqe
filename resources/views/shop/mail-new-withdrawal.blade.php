<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('shop.withdrawal_mail.text', ['name' => $withdrawal->name, 'number' => $withdrawal->order_number])) !!}

{!! \App\Core\Mail\PlainText::inline($withdrawal->email) !!}, {{ $time }}

@if ($withdrawal->what)
{!! \App\Core\Mail\PlainText::html($withdrawal->what) !!}
@endif

{{ __($withdrawal->order_id ? 'shop.withdrawal_mail.found' : 'shop.withdrawal_mail.not_found') }}

<x-mail::button :url="$link">
{{ __('shop.mail.open') }}
</x-mail::button>
</x-mail::message>
