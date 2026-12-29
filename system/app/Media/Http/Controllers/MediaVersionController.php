<?php

declare(strict_types=1);

namespace App\Media\Http\Controllers;

use App\Core\Models\User;
use App\Media\Library\MediaPresenter;
use App\Media\Library\MediaService;
use App\Media\Library\MediaVersions;
use App\Media\MediaException;
use App\Media\Models\Media;
use App\Media\Models\MediaVersion;
use App\Media\Uploads\FileTypes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The earlier files of a media (D-182). Access is checked by the "can" middleware of the routes. */
final readonly class MediaVersionController
{
    public function __construct(private MediaService $media, private MediaPresenter $presenter) {}

    public function file(Media $media, MediaVersion $version, MediaVersions $versions): BinaryFileResponse
    {
        abort_unless($version->media_id === $media->id && is_file($versions->path($version)), 404);

        return response()->file($versions->path($version), [
            'Content-Type' => FileTypes::mime($version->extension),
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function restore(Request $request, Media $media, MediaVersion $version): JsonResponse
    {
        abort_unless($version->media_id === $media->id, 404);

        try {
            $this->media->restore($media, $version, $this->user($request));
        } catch (MediaException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($this->presenter->details($media->refresh()));
    }

    public function destroy(Request $request, Media $media, MediaVersion $version): JsonResponse
    {
        abort_unless($version->media_id === $media->id, 404);
        $this->media->deleteVersion($media, $version, $this->user($request));

        return response()->json($this->presenter->details($media));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
