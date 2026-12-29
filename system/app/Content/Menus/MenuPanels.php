<?php

declare(strict_types=1);

namespace App\Content\Menus;

use Closure;

/**
 * What can drop down under a menu item in place of a plain list (D-174):
 * an entry some module draws. Without such a module there is nothing to pick.
 */
final class MenuPanels
{
    /** @var list<Closure(): list<array{id: string, title: string, url: string|null}>> */
    private array $sources = [];

    /** @param Closure(): list<array{id: string, title: string, url: string|null}> $source  url: where it is edited, for who may */
    public function offer(Closure $source): void
    {
        $this->sources[] = $source;
    }

    /** @return list<array{id: string, title: string, url: string|null}> */
    public function all(): array
    {
        return array_merge([], ...array_map(fn (Closure $source): array => $source(), $this->sources));
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_column($this->all(), 'id');
    }
}
