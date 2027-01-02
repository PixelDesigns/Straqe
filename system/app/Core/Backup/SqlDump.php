<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\System\Value;
use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Mysql;
use RuntimeException;

/**
 * The database of a backup (M14), in the updater's format
 * (Standalone\DatabaseDump): one statement a line, so it can stop and go on
 * anywhere and comes back line by line; and a normal .sql file too. On the
 * application's own connection, so it sees what the application sees.
 */
final class SqlDump
{
    private const int ROWS = 500;

    private const int STATEMENT_BYTES = 262144;

    /** The same session on both ways, so every value comes back unchanged. */
    public const string SESSION = "SET time_zone = '+00:00', sql_mode = 'NO_AUTO_VALUE_ON_ZERO', FOREIGN_KEY_CHECKS = 0";

    /**
     * @param  array{tables: list<string>, table: int, row: int, bytes: int}  $position
     * @return array{tables: list<string>, table: int, row: int, bytes: int}
     */
    public static function save(string $file, array $position, float $deadline): array
    {
        $handle = fopen($file, 'c');

        if ($handle === false) {
            throw new RuntimeException('The database backup cannot be written.');
        }

        // Cuts off what an interrupted step may have left behind.
        ftruncate($handle, max(0, $position['bytes']));
        fseek($handle, $position['bytes']);
        @chmod($file, 0600);

        if ($position['bytes'] === 0) {
            fwrite($handle, self::SESSION.";\n");
        }

        $pdo = DB::connection()->getPdo();

        while ($position['table'] < count($position['tables'])) {
            $table = $position['tables'][$position['table']];
            $name = self::name($table);

            if ($position['row'] === 0) {
                $create = (array) DB::selectOne('SHOW CREATE TABLE '.$name);
                fwrite($handle, "DROP TABLE IF EXISTS {$name};\n".str_replace(["\r", "\n"], ' ', Value::string(end($create))).";\n");
            }

            $key = array_map(fn (mixed $row): string => self::name(Value::string(data_get($row, 'Column_name'))), DB::select('SHOW KEYS FROM '.$name." WHERE Key_name = 'PRIMARY'"));
            $rows = $pdo->query("SELECT * FROM {$name}".($key === [] ? '' : ' ORDER BY '.implode(',', $key)).' LIMIT '.self::ROWS.' OFFSET '.$position['row'], PDO::FETCH_NUM);
            $values = [];
            $bytes = 0;
            $count = 0;

            foreach ($rows ?: [] as $row) {
                /** @var list<mixed> $row */
                $value = '('.implode(',', array_map(fn (mixed $cell): string => $cell === null ? 'NULL' : (string) $pdo->quote(Value::string($cell)), $row)).')';
                $values[] = $value;
                $bytes += strlen($value);
                $count++;

                if ($bytes >= self::STATEMENT_BYTES) {
                    fwrite($handle, "INSERT INTO {$name} VALUES ".implode(',', $values).";\n");
                    $values = [];
                    $bytes = 0;
                }
            }

            if ($values !== []) {
                fwrite($handle, "INSERT INTO {$name} VALUES ".implode(',', $values).";\n");
            }

            if ($count < self::ROWS) {
                $position['table']++;
                $position['row'] = 0;
            } else {
                $position['row'] += $count;
            }

            $position['bytes'] = (int) ftell($handle);

            if (microtime(true) >= $deadline) {
                break;
            }
        }

        if (! fflush($handle) || ! fclose($handle)) {
            throw new RuntimeException('The database backup cannot be written.');
        }

        return $position;
    }

    /**
     * Runs the lines of a dump from an offset until the deadline. The file
     * may come from a computer: only what save() writes is run, over the
     * tables named, one statement a line on a connection that takes no more.
     *
     * @param  list<string>  $tables
     * @return int|null the next offset, null when finished
     */
    public static function run(string $file, int $offset, float $deadline, array $tables): ?int
    {
        $handle = fopen($file, 'r');

        if ($handle === false) {
            throw new RuntimeException('The database of the backup cannot be read.');
        }

        $pdo = self::oneStatementOnly();
        $pdo->exec(self::SESSION);
        fseek($handle, $offset);

        try {
            while (($line = fgets($handle)) !== false) {
                $statement = rtrim($line, ";\r\n");

                if ($statement !== '' && $statement !== self::SESSION) {
                    if (preg_match('/^(?:DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `([A-Za-z0-9_]+)`(?= VALUES \(| \(|$)/', $statement, $match) !== 1 || ! in_array($match[1], $tables, true)) {
                        throw new RuntimeException('The database of the backup has a statement that does not belong there.');
                    }

                    $pdo->exec($statement);
                }

                if (microtime(true) >= $deadline) {
                    return (int) ftell($handle);
                }
            }
        } finally {
            fclose($handle);
        }

        return null;
    }

    private static function oneStatementOnly(): PDO
    {
        /** @var array<string, mixed> $config */
        $config = config('database.connections.'.config()->string('database.default'));
        $config['options'] = [Mysql::ATTR_MULTI_STATEMENTS => false] + (is_array($config['options'] ?? null) ? $config['options'] : []);
        config(['database.connections.cms_restore' => $config]);

        return DB::connection('cms_restore')->getPdo();
    }

    public static function name(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }
}
