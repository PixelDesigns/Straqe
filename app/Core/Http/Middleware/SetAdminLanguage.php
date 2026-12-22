<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin and the installer speak the language of who uses them. Runs
 * before the route's models are found: the content types name themselves.
 */
class SetAdminLanguage
{
    private const string SESSION = 'install.language';

    public function __construct(private readonly AdminLanguage $languages) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $admin = trim(config()->string('cms.admin_path'), '/');

        if ($request->is('install', 'install/*')) {
            $language = $this->ofInstaller($request);
        } elseif ($request->is($admin, "{$admin}/*")) {
            $user = $request->user();
            $remembered = $request->cookie(AdminLanguage::COOKIE);
            $language = match (true) {
                $user instanceof User => $this->languages->ofUser($user),
                AdminLanguage::has($remembered) => $remembered,
                default => $this->languages->ofSite(),
            };
        } else {
            return $next($request);
        }

        if ($request->cookie(AdminLanguage::COOKIE) !== $language) {
            Cookie::queue(AdminLanguage::COOKIE, $language, 60 * 24 * 365);
        }

        app()->setLocale($language);

        return $next($request);
    }

    private function ofInstaller(Request $request): string
    {
        $asked = $request->query('language');

        if (AdminLanguage::has($asked)) {
            $request->session()->put(self::SESSION, $asked);

            return $asked;
        }

        $chosen = $request->session()->get(self::SESSION);

        return AdminLanguage::has($chosen) ? $chosen : AdminLanguage::ofBrowser($request);
    }
}
