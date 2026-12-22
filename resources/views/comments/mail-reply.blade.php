<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('comments.mail.reply_intro', ['name' => $reply->name, 'title' => $reply->entry->title])) !!}

{!! \App\Core\Mail\PlainText::html($reply->body) !!}

<x-mail::button :url="$link">
{{ __('comments.mail.read') }}
</x-mail::button>

<small>{{ __('comments.mail.why') }} <a href="{{ $unsubscribe }}">{{ __('comments.mail.unsubscribe') }}</a></small>
</x-mail::message>
