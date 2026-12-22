<?php

declare(strict_types=1);

namespace App\Comments;

use App\Comments\Models\Comment;
use App\Core\Privacy\PersonalDataSource;
use Carbon\CarbonInterface;

/** The comments as personal data (M10.4–M10.5): found by the writer's e-mail address. */
final readonly class CommentData implements PersonalDataSource
{
    public function __construct(private CommentService $comments) {}

    public function label(): string
    {
        return (string) __('comments.privacy_label');
    }

    public function find(string $email): array
    {
        return array_values(Comment::query()->with('entry')->where('email', $email)->latest('created_at')->get()->map(fn (Comment $comment): array => [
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
        /** @var list<string> $ids */
        $ids = Comment::query()->where('email', $email)->pluck('id')->all();

        return $this->comments->forget($ids);
    }

    public function purge(CarbonInterface $before): int
    {
        /** @var list<string> $ids */
        $ids = Comment::query()->where('created_at', '<', $before)->pluck('id')->all();

        return $this->comments->forget($ids);
    }
}
