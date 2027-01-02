<?php

declare(strict_types=1);

namespace App\Core\Backup\Http;

use App\Core\Backup\BackupRestore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While a backup comes back (M14.2) the database is half old, half new:
 * every page answers "maintenance" for a few minutes, the one that shows how
 * the restore goes excepted. One look at a file a request.
 */
final class BlockWhileRestoring
{
    public function handle(Request $request, Closure $next): Response
    {
        // Before routing: the page that shows how it goes is known by its address.
        if (! is_file(BackupRestore::stateFile()) || $request->is(trim(config()->string('cms.admin_path'), '/').'/system/restore/*') || ! BackupRestore::isRunning()) {
            /** @var Response */
            return $next($request);
        }

        $title = (string) __('core.restore.maintenance_title');
        $text = (string) __('core.restore.maintenance_text');

        if ($request->expectsJson()) {
            return response()->json(['message' => $text], 503, ['Retry-After' => '60']);
        }

        $e = fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        return response('<!DOCTYPE html><html lang="'.app()->getLocale().'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="30">'
            .'<title>'.$e($title).'</title><style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;color:#2f2f2f}main{max-width:32rem;padding:2rem;text-align:center}</style></head>'
            .'<body><main><h1>'.$e($title).'</h1><p>'.$e($text).'</p></main></body></html>', 503, ['Retry-After' => '60']);
    }
}
