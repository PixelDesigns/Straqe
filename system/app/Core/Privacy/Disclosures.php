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
    /** @var list<Closure(): list<array{kind: string, name: string, purpose: string, kept: string, basis: string}>> */
    private array $sources = [];

    /** @param  Closure(): list<array{kind: string, name: string, purpose: string, kept: string, basis: string}>  $source  "kind": "storage" (a cookie or the browser's storage) or "service" */
    public function add(Closure $source): void
    {
        $this->sources[] = $source;
    }

    /** @return array{storage: list<array{name: string, purpose: string, kept: string, basis: string}>, services: list<array{name: string, purpose: string, kept: string, basis: string}>} */
    public function all(): array
    {
        $found = ['storage' => [], 'services' => []];

        foreach ($this->sources as $source) {
            foreach ($source() as $item) {
                $found[$item['kind'] === 'storage' ? 'storage' : 'services'][] = ['name' => $item['name'], 'purpose' => $item['purpose'], 'kept' => $item['kept'], 'basis' => $item['basis']];
            }
        }

        return $found;
    }

    /**
     * One line of a module's list, with its texts from disclosures.php.
     *
     * @return array{kind: string, name: string, purpose: string, kept: string, basis: string}
     */
    public static function item(string $kind, string $key, string $name, string $basis = 'necessary'): array
    {
        return ['kind' => $kind, 'name' => $name, 'purpose' => (string) __("disclosures.{$key}.purpose"), 'kept' => (string) __("disclosures.{$key}.kept"), 'basis' => (string) __("disclosures.basis.{$basis}")];
    }
}
