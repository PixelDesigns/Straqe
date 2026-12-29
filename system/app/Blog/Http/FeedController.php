<?php

declare(strict_types=1);

namespace App\Blog\Http;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Placeholders;
use App\Content\PublicUrls;
use App\Content\Schema\SchemaRepository;
use App\Core\Settings\Settings;
use Illuminate\Http\Response;

/**
 * The blog's RSS feed (FRONTEND.md 6.): the latest twenty published posts
 * with the start of their text, at {blog address}/feed.
 */
final readonly class FeedController
{
    private const int ITEMS = 20;

    public function __invoke(Settings $settings, SchemaRepository $schema, Locales $locales, PublicUrls $urls, ?string $locale = null): Response
    {
        // The site's own language has no prefix; another one must be a language of the site.
        abort_if($locale !== null && ($locale === $locales->default() || ! $locales->has($locale)), 404);
        $locale ??= $locales->default();
        $locales->use($locale);
        $base = rtrim(config()->string('app.url'), '/');
        $type = $schema->get()->type('post');
        abort_if($type === null, 404);
        $posts = Entry::query()
            ->where('type', 'post')
            ->where('locale', $locale)
            ->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->open()
            ->whereNotNull('path')
            ->orderByDesc('published_at')
            ->limit(self::ITEMS)
            ->get(['id', 'type', 'locale', 'translation_group', 'title', 'path', 'search_text', 'published_at', 'updated_at']);
        $xml = fn (string $text): string => htmlspecialchars($text, ENT_XML1 | ENT_QUOTES);
        $channel = $settings->string('site.name');
        $items = '';

        foreach ($posts as $post) {
            $link = $base.$urls->entry($post);
            $items .= '<item>'
                .'<title>'.$xml($post->title).'</title>'
                .'<link>'.$xml($link).'</link>'
                .'<guid isPermaLink="true">'.$xml($link).'</guid>'
                .'<pubDate>'.($post->published_at ?? $post->updated_at)->toRfc2822String().'</pubDate>'
                .'<description>'.$xml(self::excerpt((string) $post->search_text)).'</description>'
                ."</item>\n";
        }

        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
            .'<title>'.$xml($channel).'</title>'
            .'<link>'.$xml($base.$urls->archive($type, $locale)).'</link>'
            .'<description>'.$xml($settings->string('seo.description') ?: $type->plural).'</description>'
            .'<language>'.$xml($locale).'</language>'
            .'<atom:link href="'.$xml($base.$urls->archive($type, $locale).'/feed').'" rel="self" type="application/rss+xml"/>'
            ."\n".$items.'</channel></rss>'."\n";

        return response(app(Placeholders::class)->html($body))
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=1800');
    }

    private static function excerpt(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) <= 300 ? $text : rtrim(mb_substr($text, 0, 300)).'…';
    }
}
