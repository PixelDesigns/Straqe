<x-mail::message>
@if ($name !== '')
{!! \App\Core\Mail\PlainText::inline(__('shop_public.mail.hello', ['name' => $name])) !!}

@endif
{{ __('shop_public.reminder.text') }}

<x-mail::table>
| {{ __('shop_public.cart.item') }} | {{ __('shop_public.cart.sum') }} |
|:--|--:|
@foreach ($lines as $line)
| {!! $line['quantity'].' × '.\App\Core\Mail\PlainText::inline($line['name']) !!} | {{ $line['price'] }} |
@endforeach
</x-mail::table>

<x-mail::button :url="$back">
{{ __('shop_public.reminder.button') }}
</x-mail::button>

{{ __('shop_public.reminder.after') }}

<small>{{ __('shop_public.reminder.why') }} [{{ __('shop_public.reminder.unsubscribe') }}]({{ $unsubscribe }})</small>
</x-mail::message>
