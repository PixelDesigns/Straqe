<x-mail::message>
{{ __('documents.expiry.text') }}

@foreach ($rows as $row)
- [{!! \App\Core\Mail\PlainText::inline($row['title']) !!}]({{ $row['url'] }}): {{ $row['date'] }}
@endforeach
</x-mail::message>
