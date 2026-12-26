<?php

declare(strict_types=1);

namespace App\Core\System;

use Illuminate\Support\Facades\DB;

/** What the hosting has to provide. Used by the installer and the health page. */
final class ServerRequirements
{
    public const string MIN_PHP = '8.4.0';

    public const string MIN_MARIADB = '10.11.0';

    private const int MIN_MEMORY = 128 * 1024 * 1024;

    private const array EXTENSIONS = [
        'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl',
        'pdo_mysql', 'session', 'sodium', 'tokenizer', 'xml', 'zip',
    ];

    /** @return list<Check> */
    public function checks(): array
    {
        return [$this->php(), $this->extensions(), $this->images(), $this->memory(), $this->writable()];
    }

    public function passes(): bool
    {
        return ! array_any($this->checks(), fn (Check $check): bool => $check->status === CheckStatus::Error);
    }

    /** "11.4.14-MariaDB" → whether the server is a recent enough MariaDB. */
    public static function acceptsDatabase(string $version, string $minimum = self::MIN_MARIADB): bool
    {
        return stripos($version, 'mariadb') !== false
            // Old clients see a "5.5.5-" prefix before the real version.
            && preg_match('/(\d+\.\d+\.\d+)-mariadb/i', $version, $match) === 1
            && version_compare($match[1], $minimum, '>=');
    }

    public function database(): Check
    {
        $version = DB::scalar('select version()');
        $version = is_string($version) ? $version : '';

        return new Check(
            'database',
            self::acceptsDatabase($version) ? CheckStatus::Ok : CheckStatus::Error,
            $version,
            __('system.hints.database', ['version' => self::MIN_MARIADB]),
        );
    }

    private function php(): Check
    {
        return new Check(
            'php',
            version_compare(PHP_VERSION, self::MIN_PHP, '>=') ? CheckStatus::Ok : CheckStatus::Error,
            PHP_VERSION,
            __('system.hints.php', ['version' => self::MIN_PHP]),
        );
    }

    private function extensions(): Check
    {
        $missing = array_values(array_filter(self::EXTENSIONS, fn (string $name): bool => ! extension_loaded($name)));

        return new Check(
            'extensions',
            $missing === [] ? CheckStatus::Ok : CheckStatus::Error,
            $missing === [] ? __('system.values.all_present') : implode(', ', $missing),
            __('system.hints.extensions'),
        );
    }

    private function images(): Check
    {
        $available = array_values(array_filter(['imagick', 'gd'], extension_loaded(...)));

        return new Check(
            'images',
            $available === [] ? CheckStatus::Warning : CheckStatus::Ok,
            $available === [] ? __('system.values.missing') : implode(', ', $available),
            __('system.hints.images'),
        );
    }

    private function memory(): Check
    {
        $limit = (string) ini_get('memory_limit');
        $bytes = ini_parse_quantity($limit === '' ? '-1' : $limit);

        return new Check(
            'memory',
            $bytes === -1 || $bytes >= self::MIN_MEMORY ? CheckStatus::Ok : CheckStatus::Error,
            $bytes === -1 ? __('system.values.unlimited') : $limit,
            __('system.hints.memory'),
        );
    }

    private function writable(): Check
    {
        $blocked = array_values(array_map(Layout::shown(...), array_filter(
            [storage_path(), storage_path('framework/views'), storage_path('logs'), app()->bootstrapPath('cache')],
            fn (string $path): bool => ! is_writable($path),
        )));

        return new Check(
            'writable',
            $blocked === [] ? CheckStatus::Ok : CheckStatus::Error,
            $blocked === [] ? __('system.values.writable') : implode(', ', $blocked),
            __('system.hints.writable'),
        );
    }
}
