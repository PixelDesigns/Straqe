<?php

declare(strict_types=1);

namespace App\Core\Http;

use Illuminate\Support\Facades\Vite;

/**
 * The script files one page of the admin needs beside app.ts: its own, all
 * it imports, and the texts in the user's language. Named in the head they
 * arrive side by side; otherwise the browser learns of each only when the
 * one before it has run.
 */
final class PagePreloads
{
    /** @return list<string> addresses */
    public static function for(string $component, string $locale): array
    {
        $file = public_path('assets/admin/manifest.json');

        if (Vite::isRunningHot() || ! is_file($file)) {
            return [];
        }

        /** @var array<string, array{file: string, imports?: list<string>}> $manifest */
        $manifest = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        // What app.ts imports itself is in the head already (the @vite of app.blade.php).
        $seen = self::imports($manifest, 'resources/js/app.ts', []);
        $wanted = $seen;

        foreach (["resources/js/pages/{$component}.vue", "resources/lang/{$locale}/ui.json"] as $entry) {
            $wanted = self::imports($manifest, $entry, $wanted);
        }

        return array_map(
            fn (string $key): string => asset('assets/admin/'.$manifest[$key]['file']),
            array_keys(array_diff_key($wanted, $seen)),
        );
    }

    /**
     * @param  array<string, array{file: string, imports?: list<string>}>  $manifest
     * @param  array<string, true>  $seen
     * @return array<string, true>
     */
    private static function imports(array $manifest, string $key, array $seen): array
    {
        if (isset($seen[$key]) || ! isset($manifest[$key])) {
            return $seen;
        }

        $seen[$key] = true;

        foreach ($manifest[$key]['imports'] ?? [] as $import) {
            $seen = self::imports($manifest, $import, $seen);
        }

        return $seen;
    }
}
