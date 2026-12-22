<?php

declare(strict_types=1);

namespace App\Comments\Mail;

use App\Comments\Models\Comment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the site: a comment waits for approval. */
class NewComment extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $commentId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('comments.mail.new_subject', ['title' => $this->comment()->entry->title]));
    }

    public function content(): Content
    {
        $comment = $this->comment();

        return new Content(markdown: 'comments.mail-new', with: [
            'comment' => $comment,
            'link' => route('comments.index'),
        ]);
    }

    private function comment(): Comment
    {
        return Comment::query()->with('entry')->findOrFail($this->commentId);
    }
}
