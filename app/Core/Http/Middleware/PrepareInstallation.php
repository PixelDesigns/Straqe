<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use App\Core\Install\EnvironmentFile;
use App\Core\Install\Installation;
use App\Core\Install\InstallCode;
use App\Core\Language\AdminLanguage;
use Closure;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs before the "web" group. Closes the installer once it has been used, and
 * creates the .env file with the APP_KEY that sessions need.
 */
class PrepareInstallation
{
    public function __construct(
        private readonly Installation $installation,
        private readonly EnvironmentFile $environment,
        private readonly InstallCode $code,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->installation->isInstalled(), Response::HTTP_NOT_FOUND);
        // For the page below, before there is a session (SetAdminLanguage).
        app()->setLocale(AdminLanguage::ofBrowser($request));

        try {
            $this->code->ensureExists();

            if (blank(config('app.key'))) {
                $key = 'base64:'.base64_encode(Encrypter::generateKey(config()->string('app.cipher')));
                $this->environment->set([
                    'APP_ENV' => 'production',
                    'APP_DEBUG' => 'false',
                    'APP_KEY' => $key,
                ]);

                // The next request reads the new file. This one needs the key as
                // well: Laravel still creates the session middleware at its end.
                config(['app.key' => $key]);

                return redirect('/install');
            }
        } catch (RuntimeException) {
            return response()->view('install.not-writable', status: Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $next($request);
    }
}
