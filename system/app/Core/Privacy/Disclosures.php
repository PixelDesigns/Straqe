<?php

declare(strict_types=1);

namespace App\Core\Privacy;

use Closure;

/**
 * What the site keeps in a visitor's browser and which outside services get
 * data, as it is set up right now (audit 2026-12, D-132): the list a
 * privacy notice and a cookie notice need (GDPR 13., 30.). Every module
 * tells of its own; the Privacy page of the admin prints them.
 */
final class Disclosures
{
    /** @var list<Closure(): list<array{kind: string, name: string, purpose: string, kept: string, basis: string, group: string}>> */
    private array $sources = [];

    /** @param  Closure(): list<array{kind: string, name: string, purpose: string, kept: string, basis: string, group: string}>  $source  "kind": "storage" (a cookie or the browser's storage), "service" or "own" (the site's own, without either); "group": the key of its basis */
    public function add(Closure $source): void
    {
        $this->sources[] = $source;
    }

    /** @return array{storage: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>, services: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>, own: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>} */
    public function all(): array
    {
        $found = ['storage' => [], 'services' => [], 'own' => []];

        foreach ($this->sources as $source) {
            foreach ($source() as $item) {
                $found[match ($item['kind']) {
                    'storage' => 'storage', 'own' => 'own', default => 'services'
                }][] = ['name' => $item['name'], 'purpose' => $item['purpose'], 'kept' => $item['kept'], 'basis' => $item['basis'], 'group' => $item['group']];
            }
        }

        return $found;
    }

    /**
     * One line of a module's list, with its texts from disclosures.php.
     *
     * @return array{kind: string, name: string, purpose: string, kept: string, basis: string, group: string}
     */
    public static function item(string $kind, string $key, string $name, string $basis = 'necessary'): array
    {
        return self::line($kind, $name, (string) __("disclosures.{$key}.purpose"), (string) __("disclosures.{$key}.kept"), $basis);
    }

    /** @return array{kind: string, name: string, purpose: string, kept: string, basis: string, group: string} a line with words of its own (the site's) */
    public static function line(string $kind, string $name, string $purpose, string $kept, string $basis): array
    {
        return ['kind' => $kind, 'name' => $name, 'purpose' => $purpose, 'kept' => $kept, 'basis' => (string) __("disclosures.basis.{$basis}"), 'group' => $basis];
    }
}
