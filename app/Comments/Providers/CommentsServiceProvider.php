<?php

declare(strict_types=1);

namespace App\Comments\Providers;

use App\Comments\CommentData;
use App\Comments\CommentEmbed;
use App\Comments\Http\Controllers\UnsubscribeController;
use App\Comments\Models\Comment;
use App\Content\Embeds\Embeds;
use App\Core\Access\CapabilityRegistry;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Navigation\Navigation;
use App\Core\Privacy\PersonalData;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The Comments module (M10.5): comments under the blog posts, always
 * moderated, replies one level deep. It needs the Blog module.
 */
class CommentsServiceProvider extends ServiceProvider
{
    public function boot(CapabilityRegistry $capabilities, Navigation $navigation, Embeds $embeds, PersonalData $personalData): void
    {
        $capabilities->register('comments', ['comments.moderate']);
        $navigation->register('content', 'comments', 'comments.index', 'message', 'comments.moderate', 990, section: 'type.post');

        // Drawn under every blog post, sent back to the post's own address (D-085).
        $embeds->add(CommentEmbed::KIND, $this->app->make(CommentEmbed::class));
        $embeds->appendTo('post', CommentEmbed::KIND);
        $personalData->register('comments', fn (): CommentData => $this->app->make(CommentData::class));

        $this->callAfterResolving(DashboardCards::class, fn (DashboardCards $cards) => $cards->register('comments', 'comments.moderate', 30, function (): DashboardCard {
            $pending = Comment::query()->with('entry:id,title')->where('status', Comment::PENDING)->latest('created_at')->latest('id');

            return new DashboardCard((string) __('comments.card.title'), 'message', (string) (clone $pending)->count(), (string) __('comments.card.note'), route('comments.index', absolute: false),
                array_values($pending->limit(3)->get()->map(fn (Comment $comment): array => ['label' => $comment->entry->title, 'value' => (string) $comment->created_at->diffForHumans()])->all()));
        }));

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/comments.php'));
            // From the reply e-mail; public, so without a session.
            Route::get('hozzaszolas/leiratkozas/{token}', UnsubscribeController::class)->name('comments.unsubscribe');
        }
    }
}
