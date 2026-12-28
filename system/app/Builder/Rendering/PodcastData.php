<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * Where a podcast is on Spotify, Apple Podcasts and YouTube, read from the
 * links of their own sites, and the player of the one chosen. (Google's own
 * podcast site closed in 2024; its shows are on YouTube.) The same steps are
 * in resources/js/builder/podcastData.ts.
 */
final class PodcastData
{
    private const array NAMES = ['spotify' => 'Spotify', 'apple' => 'Apple Podcasts', 'youtube' => 'YouTube'];

    /**
     * The player of the place chosen, or of the first that has a good link.
     *
     * @param  array<string, string>  $links  by place, as they were typed
     * @return array{embed: string, kind: string, places: list<array{href: string, name: string}>}
     */
    public static function of(string $chosen, array $links, bool $dark): array
    {
        $players = [];
        $places = [];

        foreach (self::NAMES as $place => $name) {
            $url = trim($links[$place] ?? '');
            $player = preg_match('/^https:\/\/[^\x00-\x20]+$/', $url) === 1 ? self::player($place, $url, $dark) : null;

            if ($player !== null) {
                $players[$place] = $player;
                $places[] = ['href' => Html::escape($url), 'name' => $name];
            }
        }

        $player = $players[$chosen] ?? array_values($players)[0] ?? ['', ''];

        return ['embed' => Html::escape($player[0]), 'kind' => $player[1], 'places' => $places];
    }

    /** @return array{string, string}|null the address of the player, and what it shows */
    private static function player(string $place, string $url, bool $dark): ?array
    {
        if ($place === 'spotify' && preg_match('/^https:\/\/open\.spotify\.com\/(?:intl-[a-z]{2}\/)?(show|episode)\/([A-Za-z0-9]{22})/', $url, $match) === 1) {
            return ["https://open.spotify.com/embed/{$match[1]}/{$match[2]}".($dark ? '?theme=0' : ''), "spotify-{$match[1]}"];
        }

        if ($place === 'apple' && preg_match('/^https:\/\/podcasts\.apple\.com\/([a-z]{2})\/podcast\/(?:[^\/?#]+\/)?id([0-9]{5,12})(?:\?(?:[^#]*&)?i=([0-9]{5,16}))?/', $url, $match) === 1) {
            return isset($match[3])
                ? ["https://embed.podcasts.apple.com/{$match[1]}/podcast/id{$match[2]}?i={$match[3]}", 'apple-episode']
                : ["https://embed.podcasts.apple.com/{$match[1]}/podcast/id{$match[2]}", 'apple-show'];
        }

        if ($place === 'youtube' && preg_match('/^https:\/\/(?:(?:www|m|music)\.)?(?:youtube\.com|youtu\.be)\//', $url) === 1) {
            $video = BlockRenderer::embed('youtube', $url);

            if ($video !== null) {
                return [$video, 'youtube'];
            }

            if (preg_match('/[?&]list=((?:PL|UU|OL)[A-Za-z0-9_-]{10,60})(?:[&#]|$)/', $url, $match) === 1) {
                return ["https://www.youtube-nocookie.com/embed/videoseries?list={$match[1]}", 'youtube'];
            }
        }

        return null;
    }
}
