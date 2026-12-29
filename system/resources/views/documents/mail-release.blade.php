<x-mail::message>
{{ __('documents_public.shop.mail.text', ['number' => $number]) }}

**{!! \App\Core\Mail\PlainText::inline($title) !!}** ({!! \App\Core\Mail\PlainText::inline(__('documents_public.version', ['version' => $version])) !!})

@if ($note !== '')
{!! \App\Core\Mail\PlainText::html($note) !!}

@endif
<x-mail::button :url="$url">
{{ __('documents_public.link_mail.button') }}
</x-mail::button>

[{{ __('documents_public.shop.end') }}]({{ $end }})
</x-mail::message>
