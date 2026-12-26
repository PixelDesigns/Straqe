<?php

declare(strict_types=1);

namespace App\Core\Settings;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Site settings. Every key has to be defined first, with its default value.
 * Autoloaded ones are kept in one cache entry, so a request costs no query.
 */
final class Settings
{
    private const string CACHE_KEY = 'cms.settings';

    /** @var array<string, array{default: mixed, encrypted: bool, autoload: bool}> */
    private array $definitions = [];

    /** @var array<string, string>|null raw JSON by key */
    private ?array $loaded = null;

    public function __construct(private readonly Repository $cache) {}

    public function define(string $key, mixed $default = null, bool $encrypted = false, bool $autoload = true): void
    {
        $this->definitions[$key] = compact('default', 'encrypted', 'autoload');
    }

    public function get(string $key): mixed
    {
        $definition = $this->definition($key);

        $raw = $definition['autoload']
            ? ($this->autoloaded()[$key] ?? null)
            : DB::table('settings')->where('key', $key)->value('value');

        if (! is_string($raw)) {
            return $definition['default'];
        }

        $value = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

        return $definition['encrypted'] && is_string($value)
            ? json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR)
            : $value;
    }

    public function string(string $key): string
    {
        $value = $this->get($key);

        return is_scalar($value) ? (string) $value : '';
    }

    public function integer(string $key): int
    {
        $value = $this->get($key);

        return is_numeric($value) ? (int) $value : 0;
    }

    /** @param array<string, mixed> $values */
    public function set(array $values): void
    {
        $rows = [];

        foreach ($values as $key => $value) {
            $definition = $this->definition($key);
            $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            $rows[] = [
                'key' => $key,
                'value' => $definition['encrypted'] && $value !== null
                    ? json_encode(Crypt::encryptString($json), JSON_THROW_ON_ERROR)
                    : $json,
                'autoload' => $definition['autoload'],
                'updated_at' => now(),
            ];
        }

        DB::table('settings')->upsert($rows, ['key'], ['value', 'autoload', 'updated_at']);

        // The others are never in the cache: the cron's note every minute must not empty it.
        if (array_filter(array_keys($values), fn (string $key): bool => $this->definition($key)['autoload']) !== []) {
            $this->flush();
        }

        event(new SettingsChanged(array_keys($values)));
    }

    public function flush(): void
    {
        $this->loaded = null;
        $this->cache->forget(self::CACHE_KEY);
    }

    /** @return array<string, string> */
    private function autoloaded(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            /** @var array<string, string> $settings */
            $settings = $this->cache->rememberForever(
                self::CACHE_KEY,
                fn (): array => DB::table('settings')->where('autoload', true)->pluck('value', 'key')->all(),
            );
        } catch (QueryException) {
            // The table is missing while the first migrations run.
            return [];
        }

        return $this->loaded = $settings;
    }

    /** @return array{default: mixed, encrypted: bool, autoload: bool} */
    private function definition(string $key): array
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");
    }
}
