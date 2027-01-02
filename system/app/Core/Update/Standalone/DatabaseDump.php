<?php

declare(strict_types=1);

namespace App\Core\Update\Standalone;

use PDO;
use RuntimeException;

/**
 * Saves and restores the whole database in short slices. One statement per
 * line, so it can stop and go on anywhere, and is also a normal .sql file.
 *
 * Plain PHP on purpose: it has to work while the application is half replaced.
 */
final class DatabaseDump
{
    private const ROWS = 500;

    private const STATEMENT_BYTES = 262144;

    /** Their content is worthless after an update. */
    private const STRUCTURE_ONLY = ['cache', 'cache_locks'];

    /** The same session on both ways, so every value comes back unchanged. */
    private const SESSION = "SET time_zone = '+00:00', sql_mode = 'NO_AUTO_VALUE_ON_ZERO', FOREIGN_KEY_CHECKS = 0";

    private PDO $pdo;

    /** @param array{host: string, port: int, database: string, username: string, password: string, socket: string} $credentials */
    public function __construct(array $credentials, private readonly string $file)
    {
        $server = $credentials['socket'] !== ''
            ? 'unix_socket='.$credentials['socket']
            : 'host='.$credentials['host'].';port='.$credentials['port'];

        $this->pdo = new PDO(
            'mysql:'.$server.';dbname='.$credentials['database'].';charset=utf8mb4',
            $credentials['username'],
            $credentials['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM],
        );
        $this->pdo->exec(self::SESSION);
    }

    /**
     * @param  array{tables: list<string>, table: int, row: int, bytes: int}|null  $position  null to start
     * @return array{tables: list<string>, table: int, row: int, bytes: int, done: bool}
     */
    public function save(?array $position, float $deadline): array
    {
        $position ??= ['tables' => $this->tables(), 'table' => 0, 'row' => 0, 'bytes' => 0];
        $handle = $this->open('c');
        // Cuts off what an interrupted slice may have left behind.
        ftruncate($handle, max(0, $position['bytes']));
        fseek($handle, $position['bytes']);
        @chmod($this->file, 0600);

        if ($position['bytes'] === 0) {
            // Only needed when the file is imported by hand.
            $this->writeLine($handle, self::SESSION.';');
        }

        while ($position['table'] < count($position['tables'])) {
            $table = $position['tables'][$position['table']];

            if ($position['row'] === 0) {
                $this->writeLine($handle, 'DROP TABLE IF EXISTS '.$this->name($table).';');
                $this->writeLine($handle, $this->structure($table).';');
            }

            $count = in_array($table, self::STRUCTURE_ONLY, true)
                ? 0
                : $this->saveRows($handle, $table, $position['row']);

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

        return [...$position, 'done' => $position['table'] >= count($position['tables'])];
    }

    /**
     * @param  int  $offset  0 to start
     * @return int|null next offset, null when finished
     */
    public function restore(int $offset, float $deadline): ?int
    {
        if ($offset === 0) {
            // Also removes the tables the failed update has created.
            foreach ($this->tables() as $table) {
                $this->pdo->exec('DROP TABLE IF EXISTS '.$this->name($table));
            }
        }

        $handle = $this->open('r');
        fseek($handle, $offset);

        while (($line = fgets($handle)) !== false) {
            $this->pdo->exec(rtrim($line, ";\n"));

            if (microtime(true) >= $deadline) {
                return (int) ftell($handle);
            }
        }

        return null;
    }

    /** @return list<string> */
    private function tables(): array
    {
        $tables = [];

        foreach ($this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") ?: [] as $row) {
            $tables[] = self::cell($row, 0);
        }

        return $tables;
    }

    private function structure(string $table): string
    {
        $statement = $this->pdo->query('SHOW CREATE TABLE '.$this->name($table));
        $row = $statement === false ? false : $statement->fetch();

        if (! is_array($row)) {
            throw new RuntimeException("Table [{$table}] cannot be read.");
        }

        return str_replace("\n", ' ', self::cell($row, 1));
    }

    /** @param resource $handle */
    private function saveRows($handle, string $table, int $offset): int
    {
        $name = $this->name($table);
        $order = $this->primaryKey($table);
        $rows = $this->pdo->query(
            "SELECT * FROM {$name}".($order === '' ? '' : " ORDER BY {$order}").' LIMIT '.self::ROWS." OFFSET {$offset}",
        );
        $count = 0;
        $values = [];
        $bytes = 0;

        foreach ($rows ?: [] as $row) {
            $value = '('.implode(',', array_map($this->quote(...), (array) $row)).')';
            $values[] = $value;
            $bytes += strlen($value);
            $count++;

            if ($bytes >= self::STATEMENT_BYTES) {
                $this->writeLine($handle, "INSERT INTO {$name} VALUES ".implode(',', $values).';');
                $values = [];
                $bytes = 0;
            }
        }

        if ($values !== []) {
            $this->writeLine($handle, "INSERT INTO {$name} VALUES ".implode(',', $values).';');
        }

        return $count;
    }

    private function primaryKey(string $table): string
    {
        $columns = [];

        foreach ($this->pdo->query('SHOW KEYS FROM '.$this->name($table)." WHERE Key_name = 'PRIMARY'") ?: [] as $row) {
            $columns[] = $this->name(self::cell($row, 4));
        }

        return implode(',', $columns);
    }

    /** PDO escapes line breaks too, which keeps every statement on one line. */
    private function quote(mixed $value): string
    {
        return is_scalar($value) ? (string) $this->pdo->quote((string) $value) : 'NULL';
    }

    private static function cell(mixed $row, int $at): string
    {
        $value = is_array($row) ? ($row[$at] ?? null) : null;

        return is_scalar($value) ? (string) $value : '';
    }

    private function name(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    /** @param resource $handle */
    private function writeLine($handle, string $line): void
    {
        if (fwrite($handle, $line."\n") !== strlen($line) + 1) {
            throw new RuntimeException('The database backup cannot be written. Is the disk full?');
        }
    }

    /** @return resource */
    private function open(string $mode)
    {
        $handle = fopen($this->file, $mode);

        if ($handle === false) {
            throw new RuntimeException('The database backup cannot be opened.');
        }

        return $handle;
    }
}
