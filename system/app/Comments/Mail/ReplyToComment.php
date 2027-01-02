<?php

declare(strict_types=1);

namespace App\Comments\Mail;

use App\Comments\Models\Comment;
use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;
use App\Core\Mail\QueuedMail;
use App\Core\Settings\Settings;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To a commenter who asked for it: someone answered, with a link to stop these e-mails. */
class ReplyToComment extends QueuedMail
{
    public function __construct(public string $replyId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('comments.mail.reply_subject', ['site' => app(Settings::class)->string('site.name')]));
    }

    public function content(): Content
    {
        $reply = Comment::query()->with(['entry', 'parent'])->findOrFail($this->replyId);
        $path = app(PublicUrls::class)->entry($reply->entry) ?? '/';

        return new Content(markdown: 'comments.mail-reply', with: [
            'reply' => $reply,
            'link' => SiteUrl::to($path).'#hozzaszolas-'.$reply->id,
            'unsubscribe' => SiteUrl::to('hozzaszolas/leiratkozas/'.$reply->parent?->token),
        ]);
    }
}
