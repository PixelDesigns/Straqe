<?php

declare(strict_types=1);

namespace App\Core\System;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Whether the web serves what it must not (D-108). In layout "B" only the
 * .htaccess keeps site/ (.env, backups) and system/ away from visitors; a
 * server that does not read it would give them to anyone. So they are asked
 * for from outside: a harmless file put into site/, and one of the program.
 */
final class WebExposure
{
    /** @return bool|null true when something can be read from outside; null when the site did not answer */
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

            if (str_contains($this->read($address, $file), $secret)) {
                return true;
            }

            return Layout::siteOf(base_path()) !== null
                && trim($this->read($address, base_path('composer.json'))) === trim(File::get(base_path('composer.json')));
        } catch (Throwable) {
            return null;
        } finally {
            File::delete($file);
        }
    }

    private function read(string $address, string $file): string
    {
        return Http::timeout(4)->connectTimeout(3)->get(rtrim($address, '/').str_replace(Layout::root(), '', $file))->body();
    }
}
