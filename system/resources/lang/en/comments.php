<?php

declare(strict_types=1);

return [
    'card' => ['title' => 'Comments', 'note' => 'waiting for approval'],
    'privacy_label' => 'Comments',
    'fields' => [
        'name' => 'Name',
        'email' => 'E-mail address',
        'body' => 'Comment',
        'status' => 'Status',
    ],
    'status' => [
        'pending' => 'Waiting for approval',
        'approved' => 'Approved',
        'spam' => 'Spam',
    ],
    'done' => [
        'approved' => 'Comment approved.',
        'held' => 'The comment is waiting for approval again.',
        'spammed' => 'Marked as spam.',
        'replied' => 'Reply sent.',
        'deleted' => 'Comment deleted.',
    ],
    'mail' => [
        'new_subject' => 'New comment: :title',
        'new_intro' => 'A new comment arrived on “:title”. It appears once it is approved.',
        'open' => 'Open the comments',
        'reply_subject' => 'Someone replied to your comment – :site',
        'reply_intro' => ':name replied to your comment on “:title”:',
        'read' => 'Read it',
        'why' => 'You get this e-mail because you asked to be told about replies.',
        'unsubscribe' => 'No more e-mails',
    ],
    'unsubscribed' => [
        'title' => 'Unsubscribed',
        'text' => 'We will send no more e-mails about this comment.',
        'unknown' => 'This link is no longer valid.',
        'home' => 'Back to the home page',
    ],
];
