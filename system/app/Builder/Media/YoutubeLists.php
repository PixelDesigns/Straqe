<?php

declare(strict_types=1);

namespace App\Builder\Media;

use App\Content\Events\PublicContentChanged;
use App\Content\Models\Entry;
use App\Core\Http\RemoteFile;
use App\Core\Settings\Settings;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\File;

/**
 * The videos of a YouTube playlist or channel, for the video gallery. They
 * come from YouTube's public feed (no key, at most 15 videos), and so do
 * their pictures, by the server: a visitor asks YouTube for nothing before
 * the play button. The cron looks again every few hours (D-172).
 */
final readonly class YoutubeLists
{
    public const string SETTING = 'system.youtube_lists';

    /** YouTube gives no more in a feed. */
    public const int MAX_VIDEOS = 15;

    private const int MAX_LISTS = 40;

    private const int HOURS = 6;

    public function __construct(private Settings $settings) {}

    /** The id of a list or a channel, from its link. */
    public static function id(mixed $link): ?string
    {
        if (! is_string($link)) {
            return null;
        }

        return match (1) {
            preg_match('/[?&]list=((?:PL|UU|FL|OL)[A-Za-z0-9_-]{10,60})(?:[&#]|$)/', $link, $match),
            preg_match('/youtube\.com\/channel\/(UC[A-Za-z0-9_-]{22})/', $link, $match),
            preg_match('/^\s*((?:PL|UU|FL|OL|UC)[A-Za-z0-9_-]{10,60})\s*$/', $link, $match) => $match[1],
            default => null,
        };
    }

    /**
     * The videos known of a list, like the entries of a query. An unknown
     * list is noted, and the cron fetches it within minutes.
     *
     * @return list<array<string, array{kind: string, value: string}>>
     */
    public function rows(string $id, int $limit): array
    {
        $lists = $this->all();

        if (! isset($lists[$id])) {
            $this->keep([...$lists, $id => ['at' => 0, 'videos' => []]]);

            return [];
        }

        return array_map(fn (array $video): array => [
            'title' => ['kind' => 'text', 'value' => $video['title']],
            'url' => ['kind' => 'url', 'value' => "https://www.youtube.com/watch?v={$video['id']}"],
            'image' => ['kind' => 'media', 'value' => is_file(self::file($video['id'])) ? "yt-{$video['id']}" : ''],
        ], array_slice($lists[$id]['videos'], 0, max(1, min(self::MAX_VIDEOS, $limit))));
    }

    /**
     * Fetches the lists of a tree that are not known yet, while the builder waits.
     *
     * @param  list<array<string, mixed>>  $nodes  every element of the tree, one after the other
     */
    public function prepare(array $nodes): void
    {
        foreach ($nodes as $node) {
            $id = self::idOf($node);

            if ($id !== null && ($this->all()[$id]['at'] ?? 0) === 0) {
                $this->refresh($id);
            }
        }
    }

    /**
     * The list an element shows.
     *
     * @param  array<string, mixed>  $node
     */
    public static function idOf(array $node): ?string
    {
        $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

        return ($node['type'] ?? null) === 'video-gallery' && ($settings['source'] ?? null) === 'playlist' ? self::id($settings['playlist'] ?? null) : null;
    }

    /** One list a minute, the one looked at the longest ago; a list no page shows is forgotten. */
    public function refreshDue(): void
    {
        $lists = $this->all();
        uasort($lists, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        $id = array_key_first($lists);

        if ($id === null || $lists[$id]['at'] > now()->subHours(self::HOURS)->getTimestamp()) {
            return;
        }

        if (Entry::query()->where('blocks', 'like', "%{$id}%")->exists()) {
            $this->refresh($id);

            return;
        }

        unset($lists[$id]);
        $this->keep($lists);
        $this->sweep($lists);
    }

    /** Asks YouTube again; what it cannot answer now stays as it was. */
    public function refresh(string $id): void
    {
        $lists = $this->all();
        $known = $lists[$id]['videos'] ?? [];
        $videos = $this->fetch($id) ?? $known;
        $missing = false;

        foreach ($videos as $video) {
            if (! is_file(self::file($video['id']))) {
                $missing = $this->picture($video['id']) || $missing;
            }
        }

        $lists[$id] = ['at' => now()->getTimestamp(), 'videos' => $videos];
        $this->keep($lists);

        if ($videos !== $known || $missing) {
            $this->sweep($lists);
            event(new PublicContentChanged);
        }
    }

    /** @return array{url: string, alt: string, width: int, height: int, srcset: string}|null what the templates need of a picture kept here ("yt-…") */
    public static function media(string $id): ?array
    {
        return preg_match('/^yt-([A-Za-z0-9_-]{11})$/', $id, $match) === 1
            ? ['url' => "/cache/youtube/{$match[1]}.jpg", 'alt' => '', 'width' => 480, 'height' => 360, 'srcset' => '']
            : null;
    }

    /** @return list<array{id: string, title: string}>|null null when YouTube gave no list */
    private function fetch(string $id): ?array
    {
        $file = RemoteFile::download('https://www.youtube.com/feeds/videos.xml?'.(str_starts_with($id, 'UC') ? 'channel_id' : 'playlist_id')."={$id}", 1024 * 1024);

        if ($file === null) {
            return null;
        }

        $document = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $read = $document->loadXML((string) file_get_contents($file['path']), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        @unlink($file['path']);

        if (! $read) {
            return null;
        }

        $videos = [];

        foreach ($document->getElementsByTagNameNS('http://www.w3.org/2005/Atom', 'entry') as $entry) {
            $video = self::first($entry, 'videoId');

            if (preg_match('/^[A-Za-z0-9_-]{11}$/', $video) === 1) {
                $videos[] = ['id' => $video, 'title' => mb_substr(trim(self::first($entry, 'title')), 0, 200)];
            }
        }

        return array_slice($videos, 0, self::MAX_VIDEOS);
    }

    private static function first(DOMElement $entry, string $name): string
    {
        return $entry->getElementsByTagNameNS('*', $name)->item(0)->textContent ?? '';
    }

    /** The picture of a video into the public folder of the cache; only a real JPEG. */
    private function picture(string $video): bool
    {
        $file = RemoteFile::download("https://i.ytimg.com/vi/{$video}/hqdefault.jpg", 1024 * 1024);

        if ($file === null) {
            return false;
        }

        $size = @getimagesize($file['path']);
        $good = $size !== false && $size[2] === IMAGETYPE_JPEG;

        if ($good) {
            File::ensureDirectoryExists(dirname(self::file($video)));
            File::copy($file['path'], self::file($video));
        }

        @unlink($file['path']);

        return $good;
    }

    /**
     * The pictures no list needs any more.
     *
     * @param  array<string, array{at: int, videos: list<array{id: string, title: string}>}>  $lists
     */
    private function sweep(array $lists): void
    {
        $wanted = array_column(array_merge([], ...array_column($lists, 'videos')), 'id');

        foreach (glob(dirname(self::file('x')).'/*.jpg') ?: [] as $file) {
            if (! in_array(basename($file, '.jpg'), $wanted, true)) {
                @unlink($file);
            }
        }
    }

    private static function file(string $video): string
    {
        $folder = config('cms.page_cache');

        return (is_string($folder) ? $folder : public_path('cache'))."/youtube/{$video}.jpg";
    }

    /** @return array<string, array{at: int, videos: list<array{id: string, title: string}>}> */
    private function all(): array
    {
        $lists = $this->settings->get(self::SETTING);

        /** @var array<string, array{at: int, videos: list<array{id: string, title: string}>}> */
        return is_array($lists) ? $lists : [];
    }

    /** @param array<string, array{at: int, videos: list<array{id: string, title: string}>}> $lists */
    private function keep(array $lists): void
    {
        $this->settings->set([self::SETTING => array_slice($lists, -self::MAX_LISTS, preserve_keys: true)]);
    }
}
