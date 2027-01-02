<?php

declare(strict_types=1);

namespace App\Comments;

use App\Comments\Mail\NewComment;
use App\Comments\Mail\ReplyToComment;
use App\Comments\Models\Comment;
use App\Content\Events\PublicContentChanged;
use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Every change of a comment goes through here (M10.5): the stored pages are
 * cleared when visitors would see it, and the e-mails go out.
 */
final readonly class CommentService
{
    public function __construct(private Settings $settings, private ActivityLogger $log) {}

    /** A visitor's comment: it waits for approval, the site gets an e-mail. */
    public function receive(Entry $entry, ?Comment $parent, string $name, string $email, string $body, bool $notify, string $locale): Comment
    {
        $comment = Comment::query()->forceCreate([
            'entry_id' => $entry->id,
            // A reply to a reply goes in the same thread (one level).
            'parent_id' => $parent === null ? null : ($parent->parent_id ?? $parent->id),
            'name' => $name,
            'email' => mb_strtolower($email),
            'body' => $body,
            'status' => Comment::PENDING,
            'notify' => $notify,
            'token' => $notify ? Str::random(40) : null,
            'locale' => $locale,
            'created_at' => now(),
        ]);
        $to = $this->settings->string('mail.from_address');

        if ($to !== '') {
            Mail::to($to)->locale(app(AdminLanguage::class)->ofAddress($to))->queue(new NewComment($comment->id));
        }

        return $comment;
    }

    public function approve(Comment $comment, User $user): void
    {
        $first = $comment->approved_at === null;
        $comment->forceFill(['status' => Comment::APPROVED, 'approved_at' => $comment->approved_at ?? now()])->save();
        $this->log->log('comment.approved', $comment, ['entry' => $comment->entry_id], $user);
        Event::dispatch(new PublicContentChanged);

        if ($first) {
            $this->tellParent($comment);
        }
    }

    public function hold(Comment $comment, User $user): void
    {
        $comment->forceFill(['status' => Comment::PENDING])->save();
        $this->log->log('comment.unapproved', $comment, ['entry' => $comment->entry_id], $user);
        Event::dispatch(new PublicContentChanged);
    }

    public function spam(Comment $comment, User $user): void
    {
        $comment->forceFill(['status' => Comment::SPAM])->save();
        $this->log->log('comment.spam', $comment, ['entry' => $comment->entry_id], $user);
        Event::dispatch(new PublicContentChanged);
    }

    /** The site answers: shown at once, in the name of the person answering. */
    public function reply(Comment $to, string $body, User $user): Comment
    {
        $reply = Comment::query()->forceCreate([
            'entry_id' => $to->entry_id,
            'parent_id' => $to->parent_id ?? $to->id,
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => mb_strtolower($user->email),
            'body' => $body,
            'status' => Comment::APPROVED,
            'locale' => $to->locale,
            'created_at' => now(),
            'approved_at' => now(),
        ]);
        $this->log->log('comment.replied', $reply, ['entry' => $reply->entry_id], $user);
        Event::dispatch(new PublicContentChanged);
        $this->tellParent($reply);

        return $reply;
    }

    public function delete(Comment $comment, ?User $user = null): void
    {
        $this->forget([$comment->id]);

        if ($user !== null) {
            $this->log->log('comment.deleted', null, ['entry' => $comment->entry_id], $user);
        }
    }

    /**
     * Deletes comments; their replies stay and move up, like in WordPress.
     *
     * @param  list<string>  $ids
     */
    public function forget(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $count = DB::transaction(function () use ($ids): int {
            Comment::query()->whereIn('parent_id', $ids)->update(['parent_id' => null]);

            return Value::int(Comment::query()->whereKey($ids)->delete());
        });
        Event::dispatch(new PublicContentChanged);

        return (int) $count;
    }

    /** The writer of the comment answered gets an e-mail, if they asked for one. */
    private function tellParent(Comment $reply): void
    {
        $parent = $reply->parent;

        if ($parent !== null && $parent->notify && $parent->token !== null && $parent->email !== $reply->email && $parent->status === Comment::APPROVED) {
            Mail::to($parent->email)->locale($parent->locale ?? app(AdminLanguage::class)->ofVisitors())->queue(new ReplyToComment($reply->id));
        }
    }
}
