<?php

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\System\ServerRequirements;
use App\Core\System\Value;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;

/** Tries the database settings typed into the installer. */
final class DatabaseProbe
{
    private const string CONNECTION = 'install_probe';

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $credentials
     * @return string|null translation key of the problem, null when usable
     */
    public function problem(array $credentials): ?string
    {
        config([
            'database.connections.'.self::CONNECTION => [
                ...config()->array('database.connections.mariadb'),
                ...$credentials,
                'url' => null,
                'unix_socket' => '',
                'options' => [PDO::ATTR_TIMEOUT => 5],
            ],
        ]);

        try {
            return $this->inspect();
        } catch (PDOException $exception) {
            return match (Value::int($exception->errorInfo[1] ?? $exception->getCode())) {
                1044, 1045 => 'install.database_errors.access_denied',
                1049 => 'install.database_errors.unknown_database',
                2002, 2003, 2005 => 'install.database_errors.unreachable',
                default => 'install.database_errors.other',
            };
        } finally {
            DB::purge(self::CONNECTION);
        }
    }

    private function inspect(): ?string
    {
        $connection = DB::connection(self::CONNECTION);
        $version = $connection->scalar('select version()');

        if (! is_string($version) || ! ServerRequirements::acceptsDatabase($version)) {
            return 'install.database_errors.old_version';
        }

        $schema = Schema::connection(self::CONNECTION);

        // An interrupted installation may be continued, anything else is refused.
        if ($schema->hasTable('users') && (! $schema->hasTable('migrations') || $connection->table('users')->exists())) {
            return 'install.database_errors.in_use';
        }

        return null;
    }
}
