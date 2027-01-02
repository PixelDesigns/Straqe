<?php

declare(strict_types=1);

namespace App\Comments\Http\Controllers;

use App\Comments\CommentService;
use App\Comments\Models\Comment;
use App\Content\PublicUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Blog posts → Comments: approving, answering, spam and deleting (M10.5). */
final readonly class CommentController
{
    public function __construct(private CommentService $comments) {}

    public function index(Request $request, PublicUrls $urls): Response
    {
        $status = in_array($request->query('status'), [Comment::PENDING, Comment::APPROVED, Comment::SPAM], true) ? (string) $request->query('status') : Comment::PENDING;
        $page = Comment::query()->with(['entry', 'parent'])->where('status', $status)->latest('created_at')->paginate(30)->withQueryString();

        return Inertia::render('comments/Index', [
            'status' => $status,
            'counts' => Comment::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'comments' => $page->through(fn (Comment $comment): array => [
                'id' => $comment->id,
                'name' => $comment->name,
                'email' => $comment->email,
                'body' => $comment->body,
                'status' => $comment->status,
                'staff' => $comment->user_id !== null,
                'created_at' => $comment->created_at->toIso8601String(),
                'entry' => ['id' => $comment->entry->id, 'title' => $comment->entry->title, 'url' => $urls->entry($comment->entry)],
                'parent' => $comment->parent === null ? null : ['name' => $comment->parent->name],
            ]),
        ]);
    }

    public function approve(Request $request, Comment $comment): RedirectResponse
    {
        $this->comments->approve($comment, $request->user() ?? abort(401));

        return $this->done('approved');
    }

    public function hold(Request $request, Comment $comment): RedirectResponse
    {
        $this->comments->hold($comment, $request->user() ?? abort(401));

        return $this->done('held');
    }

    public function spam(Request $request, Comment $comment): RedirectResponse
    {
        $this->comments->spam($comment, $request->user() ?? abort(401));

        return $this->done('spammed');
    }

    public function reply(Request $request, Comment $comment): RedirectResponse
    {
        /** @var array{body: string} $valid */
        $valid = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        // Answering a waiting comment approves it: the answer would hang in the air otherwise.
        if ($comment->status !== Comment::APPROVED) {
            $this->comments->approve($comment, $request->user() ?? abort(401));
        }

        $this->comments->reply($comment->refresh(), trim(str_replace("\r\n", "\n", $valid['body'])), $request->user() ?? abort(401));

        return $this->done('replied');
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        $this->comments->delete($comment, $request->user() ?? abort(401));

        return $this->done('deleted');
    }

    private function done(string $what): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __("comments.done.{$what}")]);

        return back();
    }
}
