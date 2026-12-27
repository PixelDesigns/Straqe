<?php

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Modules\Modules;
use App\Core\Settings\Settings;
use App\Core\System\Layout;
use App\Core\Users\UserService;
use Illuminate\Database\Migrations\Migrator;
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
        private Migrator $migrator,
    ) {}

    /**
     * Makes the tables, as many as the time allows: a slow host would not get
     * through all of them in one request (spec 3.3).
     *
     * @return array{done: int, total: int}
     */
    public function makeTables(float $deadline): array
    {
        if (! $this->migrator->repositoryExists()) {
            $this->migrator->getRepository()->createRepository();
        }

        $files = $this->migrator->getMigrationFiles([...$this->migrator->paths(), database_path('migrations')]);
        $waiting = array_diff_key($files, array_flip($this->migrator->getRepository()->getRan()));
        $done = count($files) - count($waiting);

        foreach ($waiting as $file) {
            $this->migrator->requireFiles([$file]);
            $this->migrator->runPending([$file]);
            $done++;

            if (microtime(true) >= $deadline) {
                break;
            }
        }

        return ['done' => $done, 'total' => count($files)];
    }

    /**
     * Once the tables are there. Can be repeated after a failure: the marker
     * file is written last.
     *
     * @param  array{first_name: string, last_name: string, email: string, password: string}  $account  the password already hashed
     * @param  array{name: string, avatar: string|null}  $profile
     * @param  array{name: string, locale: string, timezone: string, admin_path: string}  $site
     * @param  list<string>  $modules  the ones to begin with
     */
    public function install(#[\SensitiveParameter] array $account, array $profile, array $site, array $modules, string $url): User
    {
        $developer = DB::transaction(function () use ($account, $profile, $site, $url): User {
            $this->settings->set([
                'site.name' => $site['name'],
                'site.locale' => $site['locale'],
                'site.timezone' => $site['timezone'],
            ]);

            $developer = $this->users->create(
                $profile['name'],
                $account['email'],
                $account['password'],
                Role::query()->where('key', Role::DEVELOPER)->firstOrFail(),
                UserStatus::Active,
            );
            $developer->fill(['first_name' => $account['first_name'], 'last_name' => $account['last_name']]);
            $developer->avatar = $profile['avatar'];
            $developer->save();
            $this->log->log('system.installed', meta: ['version' => Installation::version()], user: $developer);

            // Inside the transaction: if the file cannot be written, the user
            // is rolled back and the step can be repeated.
            $this->environment->set([
                'APP_URL' => $url,
                'ADMIN_PATH' => $site['admin_path'],
                ...$this->publicPath(),
            ]);

            return $developer;
        });

        $this->modules->startNewSite([...SiteKinds::ALWAYS, ...$modules]);
        $this->installation->markInstalled();
        event(new SiteInstalled);
        $this->code->forget();

        return $developer;
    }

    /** @return array<string, string> */
    private function publicPath(): array
    {
        // Layout "A": cron jobs cannot detect the web root on their own.
        return public_path() === Layout::webRoot(base_path()) ? [] : ['CMS_PUBLIC_PATH' => public_path()];
    }
}
