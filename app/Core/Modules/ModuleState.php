<?php

declare(strict_types=1);

namespace App\Core\Modules;

use Illuminate\Support\Facades\File;

/**
 * What is switched off: modules (config/modules.php) and content types of the
 * site. Everything is on until it is switched off, so a site without the file
 * has all of it; only the optional modules wait until they are switched on.
 */
final class ModuleState
{
    /** @var array{modules: list<string>, types: list<string>, enabled: list<string>}|null */
    private ?array $disabled = null;

    /** @param list<string> $optional modules that are off until switched on */
    public function __construct(private readonly string $file, private readonly array $optional = []) {}

    public function isModuleEnabled(string $key): bool
    {
        return in_array($key, $this->optional, true)
            ? in_array($key, $this->disabled()['enabled'], true)
            : ! in_array($key, $this->disabled()['modules'], true);
    }

    public function isTypeEnabled(string $key): bool
    {
        return ! in_array($key, $this->disabled()['types'], true);
    }

    /** @return list<string> */
    public function disabledTypes(): array
    {
        return $this->disabled()['types'];
    }

    public function setModule(string $key, bool $enabled): void
    {
        // Both lists: what it was before does not matter if the module becomes optional, or no longer is.
        $this->set('modules', $key, $enabled);
        $this->set('enabled', $key, ! $enabled);
    }

    public function setType(string $key, bool $enabled): void
    {
        $this->set('types', $key, $enabled);
    }

    /** Changes whenever something is switched, for caches that depend on it. */
    public function fingerprint(): string
    {
        return hash('xxh128', (string) json_encode($this->disabled()));
    }

    /**
     * @param  'modules'|'types'|'enabled'  $kind
     * @param  bool  $out  whether the key leaves the list
     */
    private function set(string $kind, string $key, bool $out): void
    {
        $disabled = $this->disabled();
        $list = array_values(array_diff($disabled[$kind], [$key]));

        if (! $out) {
            $list[] = $key;
            sort($list);
        }

        $disabled[$kind] = $list;
        File::ensureDirectoryExists(dirname($this->file), 0700);

        // Written beside and renamed, so a request never reads half a file.
        $temporary = $this->file.'.'.bin2hex(random_bytes(4));
        File::put($temporary, json_encode($disabled, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
        rename($temporary, $this->file);
        $this->disabled = $disabled;
    }

    /** @return array{modules: list<string>, types: list<string>, enabled: list<string>} */
    private function disabled(): array
    {
        if ($this->disabled === null) {
            $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
            $this->disabled = [
                'modules' => self::strings(is_array($data) ? ($data['modules'] ?? []) : []),
                'types' => self::strings(is_array($data) ? ($data['types'] ?? []) : []),
                'enabled' => self::strings(is_array($data) ? ($data['enabled'] ?? []) : []),
            ];
        }

        return $this->disabled;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
