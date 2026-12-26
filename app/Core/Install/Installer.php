<?php

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\Role;
use App\Core\Models\UserStatus;
use App\Core\Modules\Modules;
use App\Core\Settings\Settings;
use App\Core\System\Layout;
use App\Core\Users\UserService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

final readonly class Installer
{
    public function __construct(
        private Installation $installation,
        private InstallCode $code,
        private EnvironmentFile $environment,
        private Settings $settings,
        private UserService $users,
        private ActivityLogger $log,
        private Modules $modules,
    ) {}

    /**
     * Can be repeated after a failure: the marker file is written last.
     *
     * @param  array{name: string, locale: string, timezone: string, admin_path: string}  $site
     */
    public function install(array $site, string $url, string $name, string $email, #[\SensitiveParameter] string $password): void
    {
        Artisan::call('migrate', ['--force' => true]);

        DB::transaction(function () use ($site, $url, $name, $email, $password): void {
            $this->settings->set([
                'site.name' => $site['name'],
                'site.locale' => $site['locale'],
                'site.timezone' => $site['timezone'],
            ]);

            $developer = $this->users->create(
                $name,
                $email,
                $password,
                Role::query()->where('key', Role::DEVELOPER)->firstOrFail(),
                UserStatus::Active,
            );
            $this->log->log('system.installed', meta: ['version' => Installation::version()], user: $developer);

            // Inside the transaction: if the file cannot be written, the user
            // is rolled back and the step can be repeated.
            $this->environment->set([
                'APP_URL' => $url,
                'ADMIN_PATH' => $site['admin_path'],
                ...$this->publicPath(),
            ]);
        });

        $this->modules->startNewSite();
        $this->installation->markInstalled();
        event(new SiteInstalled);
        $this->code->forget();
    }

    /** @return array<string, string> */
    private function publicPath(): array
    {
        // Layout "A": cron jobs cannot detect the web root on their own.
        return public_path() === Layout::webRoot(base_path()) ? [] : ['CMS_PUBLIC_PATH' => public_path()];
    }
}
