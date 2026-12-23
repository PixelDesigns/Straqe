<?php

declare(strict_types=1);

namespace App\Comments;

use App\Comments\Models\Comment;
use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\Embeds;
use App\Content\Embeds\EmbedSource;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Http\ClientIp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * The comments of a blog post through the modules' embed point (D-085):
 * drawn under every post (Embeds::appendTo), a visitor's comment comes back
 * to the post's own address. The id is the post's.
 */
final readonly class CommentEmbed implements EmbedSource
{
    public const string KIND = 'comments';

    /** Faster than this from opening the page to sending, only a robot is. */
    public const int MIN_MILLISECONDS = 3000;

    public const int PER_MINUTE = 3;

    public const int MAX_LINKS = 2;

    public function __construct(private Embeds $embeds, private CommentMarkup $markup, private CommentService $comments, private Locales $locales) {}

    /** Not picked in the builder: it comes by itself. */
    public function options(): array
    {
        return [];
    }

    public function render(string $id): string
    {
        $entry = Entry::query()->find($id);

        if ($entry === null) {
            return '';
        }

        $reply = request()->query('valasz');

        return $this->markup->render($entry, $this->embeds->state(self::KIND, $entry->id), $this->embeds->page(), is_string($reply) ? $reply : null);
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        $entry = Entry::query()->find($id);

        if ($entry === null || $entry->type !== 'post' || $entry->status !== EntryStatus::Published) {
            return new EmbedResult(false, status: 404);
        }

        $old = [...array_map(fn (string $name): string => is_string($value = $request->input($name)) ? $value : '', ['name' => 'name', 'email' => 'email', 'body' => 'body', 'parent' => 'parent']), 'notify' => $request->boolean('notify')];
        $key = 'comment:'.ClientIp::key($request);

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            return new EmbedResult(false, (string) __('public.comments_too_many'), old: $old, status: 429);
        }

        RateLimiter::hit($key, 60);
        $elapsed = $request->input('_elapsed');

        // A robot gets the same thanks, but nothing is kept.
        if (($request->input('_website') ?? '') !== '' || (is_numeric($elapsed) && (int) $elapsed < self::MIN_MILLISECONDS)
            || preg_match_all('~https?://|www\.~i', $old['body']) > self::MAX_LINKS) {
            return new EmbedResult(true);
        }

        $validator = Validator::make($old, [
            'name' => ['required', 'string', 'max:100'],
            // Needed only to send the notice of an answer (data minimisation).
            'email' => [$old['notify'] ? 'required' : 'nullable', 'string', 'email', 'max:254'],
            'body' => ['required', 'string', 'max:5000'],
        ], [], [
            'name' => __('public.comments_name'),
            'email' => __('public.comments_email'),
            'body' => __('public.comments_body'),
        ]);

        if ($validator->fails()) {
            return new EmbedResult(false, (string) __('public.comments_check'), errors: array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->messages()), old: $old, status: 422);
        }

        $parent = $old['parent'] === '' ? null : Comment::query()->where('entry_id', $entry->id)->where('status', Comment::APPROVED)->find($old['parent']);
        $this->comments->receive($entry, $parent, trim($old['name']), trim($old['email']), trim(str_replace("\r\n", "\n", $old['body'])), $old['notify'], $this->locales->current());

        return new EmbedResult(true, (string) __('public.comments_thanks'));
    }
}
