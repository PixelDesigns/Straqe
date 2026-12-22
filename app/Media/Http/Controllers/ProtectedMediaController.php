<?php

declare(strict_types=1);

namespace App\Media\Http\Controllers;

use App\Media\Library\ProtectedFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A file of a protected folder at its usual address (M11.4): to signed-in
 * users, or with a share link that expires. Anyone else finds nothing.
 */
final class ProtectedMediaController
{
    public function __invoke(Request $request, ProtectedFiles $files, string $path): BinaryFileResponse
    {
        $relative = rawurldecode($path);
        $media = $files->owner($relative);
        $absolute = $files->path($relative);

        abort_if($media === null || ! is_file($absolute), 404);
        abort_unless($request->user() !== null || URL::hasValidSignature($request), 404);

        $headers = [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (strtolower(pathinfo($relative, PATHINFO_EXTENSION)) === 'svg') {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox";
        }

        return response()->file($absolute, $headers);
    }
}
