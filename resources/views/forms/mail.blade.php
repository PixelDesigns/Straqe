<x-mail::message>
{{-- No Markdown and no HTML of the visitor gets through (PlainText). --}}
{!! \App\Core\Mail\PlainText::html($body) !!}

@if ($files !== [])
<p><strong>{{ __('forms.mail.files') }}</strong></p>
<ul>
@foreach ($files as $file)
<li><a href="{{ $file['url'] }}">{{ $file['name'] }}</a></li>
@endforeach
</ul>
@endif

@if ($link !== null)
<x-mail::button :url="$link">
{{ __('forms.mail.open') }}
</x-mail::button>
@endif
</x-mail::message>
