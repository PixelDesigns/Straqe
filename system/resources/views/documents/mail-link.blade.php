<x-mail::message>
{{ __('documents_public.link_mail.text', ['site' => $site]) }}

**{!! \App\Core\Mail\PlainText::inline($title) !!}**

<x-mail::button :url="$url">
{{ __('documents_public.link_mail.button') }}
</x-mail::button>

{{ __('documents_public.link_mail.until', ['date' => $until]) }}
</x-mail::message>
