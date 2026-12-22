<?php

declare(strict_types=1);

namespace App\Core\System;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Whether the web serves what it must not (D-108). In layout "B" only the
 * .htaccess keeps .env and storage/ away from visitors; a server that does
 * not read it would give them to anyone. A harmless file is put there, and
 * asked for from outside.
 */
final class WebExposure
{
    /** @return bool|null true when it can be read from outside; null when the site did not answer */
    public function check(string $address): ?bool
    {
        // PHP's own development server answers one request at a time: it cannot ask itself.
        if (PHP_SAPI === 'cli-server') {
            return null;
        }

        $secret = bin2hex(random_bytes(16));
        $file = storage_path('framework/cms-proba.txt');

        try {
            File::put($file, $secret);
            $body = Http::timeout(4)->connectTimeout(3)->get(rtrim($address, '/').'/storage/framework/cms-proba.txt')->body();

            return str_contains($body, $secret);
        } catch (Throwable) {
            return null;
        } finally {
            File::delete($file);
        }
    }
}
