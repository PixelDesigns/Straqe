<?php

declare(strict_types=1);

namespace App\Builder\Media;

use App\Content\Fields\MediaLibrary;
use App\Core\Http\RemoteFile;
use App\Core\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The picture of a YouTube or Vimeo video, into the media library: the
 * visitor then sees it from this site, and nothing goes to the provider
 * before the play button (the video element).
 */
final readonly class VideoPoster
{
    public function __construct(private MediaLibrary $media) {}

    /** @return string|null the media id; null when the provider gives none */
    public function fetch(string $source, string $url, User $user): ?string
    {
        foreach ($this->candidates($source, $url) as [$address, $name]) {
            $file = RemoteFile::download($address);

            if ($file !== null) {
                try {
                    return $this->media->import($file['path'], $name, $user);
                } finally {
                    @unlink($file['path']);
                }
            }
        }

        return null;
    }

    /** @return list<array{string, string}> addresses to try, with the file's name */
    private function candidates(string $source, string $url): array
    {
        if ($source === 'youtube' && preg_match('/(?:youtu\.be\/|[?&]v=|embed\/|shorts\/)([A-Za-z0-9_-]{11})/', $url, $match) === 1) {
            return [
                ["https://i.ytimg.com/vi/{$match[1]}/maxresdefault.jpg", "youtube-{$match[1]}.jpg"],
                ["https://i.ytimg.com/vi/{$match[1]}/hqdefault.jpg", "youtube-{$match[1]}.jpg"],
            ];
        }

        if ($source === 'vimeo' && preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $url, $match) === 1) {
            try {
                $thumbnail = Http::timeout(10)->get('https://vimeo.com/api/oembed.json', ['url' => "https://vimeo.com/{$match[1]}", 'width' => 1280])->json('thumbnail_url');
            } catch (ConnectionException) {
                return [];
            }

            // Only from Vimeo's own picture server.
            return is_string($thumbnail) && str_starts_with($thumbnail, 'https://i.vimeocdn.com/') ? [[$thumbnail, "vimeo-{$match[1]}.jpg"]] : [];
        }

        return [];
    }
}
