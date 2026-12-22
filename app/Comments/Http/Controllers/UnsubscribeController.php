<?php

declare(strict_types=1);

namespace App\Comments\Http\Controllers;

use App\Comments\Models\Comment;
use Illuminate\Http\Response;

/** The link in the reply e-mail: no more e-mails about that comment. Without a session, like every public page. */
final class UnsubscribeController
{
    public function __invoke(string $token): Response
    {
        $comment = strlen($token) === 40 ? Comment::query()->where('token', $token)->first() : null;
        $comment?->forceFill(['notify' => false])->save();

        if ($comment?->locale !== null) {
            app()->setLocale($comment->locale);
        }

        return response()->view('comments.unsubscribed', ['done' => $comment !== null])->header('Cache-Control', 'no-store');
    }
}
