<?php

declare(strict_types=1);

namespace App\Documents\Files;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** A permanent address as a drawing, for a label or a printed page: it stays good when a new release comes out. */
final class QrCode
{
    public static function download(string $address, string $name): Response
    {
        $svg = new Writer(new ImageRenderer(new RendererStyle(600, 4), new SvgImageBackEnd))->writeString($address);

        return new Response($svg, 200, [
            'Content-Type' => 'image/svg+xml', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'",
            'Content-Disposition' => 'attachment; filename="qr-'.(Str::slug($name) ?: 'document').'.svg"',
        ]);
    }
}
