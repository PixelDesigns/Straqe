<x-mail::message>
{!! \App\Core\Mail\PlainText::inline(__('comments.mail.new_intro', ['title' => $comment->entry->title])) !!}

**{!! \App\Core\Mail\PlainText::inline($comment->name) !!}** ({!! \App\Core\Mail\PlainText::inline($comment->email) !!})

{!! \App\Core\Mail\PlainText::html($comment->body) !!}

<x-mail::button :url="$link">
{{ __('comments.mail.open') }}
</x-mail::button>
</x-mail::message>
