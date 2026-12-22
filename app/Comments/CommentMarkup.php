<?php

declare(strict_types=1);

namespace App\Comments;

use App\Comments\Models\Comment;
use App\Content\Embeds\EmbedResult;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use Illuminate\Support\Collection;

/**
 * The comments under a blog post as the visitor gets them: the approved
 * ones in threads one level deep, and the form, which works without
 * JavaScript ("?valasz=…" answers a comment, the page is then not stored).
 */
final readonly class CommentMarkup
{
    private const string CSS = '.cms-comments{max-width:46rem;margin:3rem auto 0;padding:0 1.5rem 3rem}.cms-comments h2{margin:0 0 1.25rem;font-size:1.35rem}.cms-comment-list,.cms-comment-replies{margin:0;padding:0;list-style:none}.cms-comment{padding:1rem 0;border-top:1px solid rgba(0,0,0,.1)}.cms-comment-replies{margin:.75rem 0 0 1.5rem}.cms-comment-replies .cms-comment{padding:.75rem 0 0;border:0}.cms-comment-meta{display:flex;flex-wrap:wrap;gap:.25rem .75rem;align-items:baseline;margin:0 0 .25rem;font-size:.9rem}.cms-comment-meta time,.cms-comment-staff{opacity:.65}.cms-comment-body p{margin:0 0 .5rem}.cms-comment-reply{font-size:.9rem}.cms-comment-form{display:grid;gap:.75rem;margin-top:1.5rem}.cms-comment-form label{display:grid;gap:.25rem;font-size:.95rem}.cms-comment-form input[type=text],.cms-comment-form input[type=email],.cms-comment-form textarea{width:100%;padding:.625rem .75rem;border:1px solid #ccc;border-radius:.375rem;font:inherit;box-sizing:border-box}.cms-comment-form .cms-comment-check{display:flex;gap:.5rem;align-items:flex-start}.cms-comment-form button{justify-self:start;padding:.625rem 1rem;border:0;border-radius:.375rem;background:#1f1f1f;color:#fff;font:inherit;cursor:pointer}.cms-comment-error{margin:0;color:#b42318;font-size:.875rem}.cms-comment-hp{position:absolute;left:-9999px}.cms-comment-thanks{padding:1rem;border-radius:.375rem;background:rgba(0,128,0,.08)}.cms-comment-note{margin:0;font-size:.85rem;opacity:.75}';

    public function __construct(private PublicUrls $urls) {}

    public function render(Entry $entry, ?EmbedResult $state, string $action, ?string $replyTo): string
    {
        /** @var Collection<int, Comment> $comments */
        $comments = Comment::query()->where('entry_id', $entry->id)->where('status', Comment::APPROVED)->orderBy('created_at')->get();
        $roots = $comments->whereNull('parent_id');
        $replies = $comments->whereNotNull('parent_id')->groupBy('parent_id');
        $answering = $replyTo === null ? null : $roots->firstWhere('id', $replyTo) ?? $comments->firstWhere('id', $replyTo);

        $html = '<style>'.self::CSS.'</style><section class="cms-comments" id="hozzaszolasok" aria-labelledby="cms-comments-title">'
            .'<h2 id="cms-comments-title">'.self::e(__('public.comments_title')).($comments->isEmpty() ? '' : ' ('.$comments->count().')').'</h2>';

        if ($roots->isEmpty()) {
            $html .= '<p>'.self::e(__('public.comments_none')).'</p>';
        } else {
            $html .= '<ol class="cms-comment-list">';

            foreach ($roots as $root) {
                $html .= '<li class="cms-comment" id="hozzaszolas-'.$root->id.'">'.$this->comment($root, $action);
                $answers = $replies->get($root->id, collect());

                if ($answers->isNotEmpty()) {
                    $html .= '<ol class="cms-comment-replies">';

                    foreach ($answers as $reply) {
                        $html .= '<li class="cms-comment" id="hozzaszolas-'.$reply->id.'">'.$this->comment($reply, $action).'</li>';
                    }

                    $html .= '</ol>';
                }

                $html .= '</li>';
            }

            $html .= '</ol>';
        }

        return $html.$this->form($entry, $state, $action, $answering).'</section>';
    }

    private function comment(Comment $comment, string $action): string
    {
        $paragraphs = array_filter(preg_split('/\R{2,}/', trim($comment->body)) ?: []);
        $body = implode('', array_map(fn (string $paragraph): string => '<p>'.nl2br(self::e($paragraph), false).'</p>', $paragraphs));

        return '<article><p class="cms-comment-meta"><strong>'.self::e($comment->name).'</strong>'
            .($comment->user_id !== null ? '<span class="cms-comment-staff">'.self::e(__('public.comments_staff')).'</span>' : '')
            .'<time datetime="'.$comment->created_at->toIso8601String().'">'.self::e($comment->created_at->translatedFormat('Y. F j. H:i')).'</time></p>'
            .'<div class="cms-comment-body">'.$body.'</div>'
            .'<a class="cms-comment-reply" href="'.self::e($action).'?valasz='.$comment->id.'#hozzaszolas-urlap" rel="nofollow">'.self::e(__('public.comments_reply')).'</a></article>';
    }

    private function form(Entry $entry, ?EmbedResult $state, string $action, ?Comment $answering): string
    {
        if ($state !== null && $state->ok) {
            return '<p class="cms-comment-thanks" role="status" id="hozzaszolas-urlap">'.self::e(__('public.comments_thanks')).'</p>';
        }

        $errors = $state->errors ?? [];
        $old = $state->old ?? [];
        $parent = $answering !== null ? $answering->id : (is_string($old['parent'] ?? null) ? $old['parent'] : '');
        $value = fn (string $key): string => self::e(is_string($old[$key] ?? null) ? $old[$key] : '');
        $error = fn (string $key): string => isset($errors[$key]) ? '<p class="cms-comment-error" id="hozzaszolas-hiba-'.$key.'">'.self::e($errors[$key]).'</p>' : '';
        $invalid = fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="hozzaszolas-hiba-'.$key.'"' : '';
        $privacy = $this->privacyUrl();

        return '<form class="cms-comment-form" id="hozzaszolas-urlap" method="post" action="'.self::e($action).'#hozzaszolas-urlap">'
            .'<h3>'.self::e($answering === null ? __('public.comments_write') : __('public.comments_reply_to', ['name' => $answering->name])).'</h3>'
            .($answering === null ? '' : '<p><a href="'.self::e($action).'#hozzaszolas-urlap">'.self::e(__('public.comments_cancel_reply')).'</a></p>')
            .'<input type="hidden" name="_embed" value="'.CommentEmbed::KIND.':'.$entry->id.'">'
            .'<input type="hidden" name="parent" value="'.self::e($parent).'">'
            .'<input type="hidden" name="_elapsed" value="">'
            .'<div class="cms-comment-hp" aria-hidden="true"><label>'.self::e(__('forms.public.trap')).'<input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>'
            .'<label>'.self::e(__('public.comments_name')).'<input type="text" name="name" maxlength="100" autocomplete="name" required value="'.$value('name').'"'.$invalid('name').'></label>'.$error('name')
            .'<label>'.self::e(__('public.comments_email')).'<input type="email" name="email" maxlength="254" autocomplete="email" required value="'.$value('email').'"'.$invalid('email').'></label>'.$error('email')
            .'<label>'.self::e(__('public.comments_body')).'<textarea name="body" rows="5" maxlength="5000" required'.$invalid('body').'>'.$value('body').'</textarea></label>'.$error('body')
            .'<label class="cms-comment-check"><input type="checkbox" name="notify" value="1"'.(($old['notify'] ?? false) ? ' checked' : '').'>'.self::e(__('public.comments_notify')).'</label>'
            .($privacy === null ? '' : '<p class="cms-comment-note">'.self::e(__('public.comments_privacy')).' <a href="'.self::e($privacy).'">'.self::e(__('public.comments_privacy_link')).'</a></p>')
            .($state !== null && $state->message !== '' ? '<p class="cms-comment-error" role="alert">'.self::e($state->message).'</p>' : '')
            .'<button type="submit">'.self::e(__('public.comments_send')).'</button></form>'
            .'<script>(function(f){var t=Date.now();f.addEventListener("submit",function(){f.elements._elapsed.value=String(Date.now()-t)})})(document.currentScript.previousElementSibling);</script>';
    }

    private function privacyUrl(): ?string
    {
        return $this->urls->page('consent.privacy_page');
    }

    private static function e(mixed $text): string
    {
        return htmlspecialchars(is_string($text) ? $text : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
