<?php

declare(strict_types=1);

namespace App\Blog\Providers;

use App\Blog\Http\FeedController;
use App\Content\ListPrefixes;
use App\Content\Schema\SchemaFolders;
use App\Content\Schema\SchemaRepository;
use App\Core\Install\Installation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** The blog module: posts, categories and tags. Switched off, they disappear. */
class BlogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions');
    }

    public function boot(SchemaRepository $schema): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        // The RSS feed, at the blog's address: /blog/feed. No session, like the pages.
        $prefix = rtrim($schema->get()->type('post')->urlPrefix ?? '/blog', '/');
        Route::get(ltrim("{$prefix}/feed", '/'), FeedController::class)->name('blog.feed');
        // In another language of the site: /en/blog/feed (the controller checks the language).
        Route::get('{locale}'."{$prefix}/feed", FeedController::class)->where('locale', '[a-z]{2}')->name('blog.feed.localized');

        // A language with its own address for the blog (M13.3): /en/news/feed.
        if ($this->app->make(Installation::class)->isInstalled()) {
            foreach ($this->app->make(ListPrefixes::class)->all()['type:post'] ?? [] as $locale => $own) {
                if (preg_match('/^[a-z]{2}$/', $locale) === 1 && preg_match(ListPrefixes::PATTERN, $own) === 1) {
                    Route::get('{locale}/'.$own.'/feed', FeedController::class)->where('locale', $locale)->name("blog.feed.{$locale}");
                }
            }
        }
    }
}
