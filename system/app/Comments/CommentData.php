<?php

declare(strict_types=1);

namespace App\Comments;

use App\Comments\Models\Comment;
use App\Core\Privacy\EmailMatch;
use App\Core\Privacy\PersonalDataSource;
use Carbon\CarbonInterface;

/** The comments as personal data (M10.4–M10.5): found by the writer's e-mail address. */
final readonly class CommentData implements PersonalDataSource
{
    public const int SPAM_DAYS = 30;

    public function __construct(private CommentService $comments) {}

    public function label(): string
    {
        return (string) __('comments.privacy_label');
    }

    public function find(string $email): array
    {
        // A comment may have no address: an empty search is nobody's, not all of theirs.
        if ($email === '') {
            return [];
        }

        return array_values(EmailMatch::on(Comment::query()->with('entry'), $email)->latest('created_at')->get()->map(fn (Comment $comment): array => [
            'id' => $comment->id,
            'title' => $comment->entry->title,
            'date' => $comment->created_at->format('Y-m-d H:i'),
            'fields' => [
                (string) __('comments.fields.name') => $comment->name,
                (string) __('comments.fields.email') => $comment->email,
                (string) __('comments.fields.body') => $comment->body,
                (string) __('comments.fields.status') => (string) __('comments.status.'.$comment->status),
            ],
            'files' => [],
        ])->all());
    }

    public function erase(string $email): int
    {
        if ($email === '') {
            return 0;
        }

        /** @var list<string> $ids */
        $ids = EmailMatch::on(Comment::query(), $email)->pluck('id')->all();

        return $this->comments->forget($ids);
    }

    /** What was judged spam is nobody's words worth keeping: it goes after a month, whatever the site keeps. */
    public function forgetSpam(): int
    {
        /** @var list<string> $ids */
        $ids = Comment::query()->where('status', Comment::SPAM)->where('created_at', '<', now()->subDays(self::SPAM_DAYS))->pluck('id')->all();

        return $ids === [] ? 0 : $this->comments->forget($ids);
    }

    public function purge(CarbonInterface $before): int
    {
        /** @var list<string> $ids */
        $ids = Comment::query()->where('created_at', '<', $before)->pluck('id')->all();

        return $this->comments->forget($ids);
    }
}
