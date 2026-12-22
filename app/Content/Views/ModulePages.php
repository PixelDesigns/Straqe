<?php

declare(strict_types=1);

namespace App\Content\Views;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The public pages of the modules, by their first address part: "kosar" (also "/en/kosar"). They win over an entry. */
final class ModulePages
{
    /** @var array<string, Closure(Request, string): (ModulePage|Response|null)> */
    private array $pages = [];

    /** The page being drawn: its embed shows it in the template (ShopPageEmbed). */
    private ?ModulePage $showing = null;

    public function show(?ModulePage $page): void
    {
        $this->showing = $page;
    }

    /** The HTML of the page being drawn, when it is the one the embed asks for. */
    public function showing(string $embed): ?string
    {
        return $this->showing !== null && $this->showing->embed === $embed ? $this->showing->html : null;
    }

    /** @param Closure(Request, string): (ModulePage|Response|null) $handler gets the rest of the address; null is "not found"; a response of its own (a redirect, a file) goes out as it is */
    public function add(string $path, Closure $handler): void
    {
        $this->pages[$path] = $handler;
    }

    /** @return list<string> */
    public function paths(): array
    {
        return array_map(strval(...), array_keys($this->pages));
    }

    /**
     * @param  string  $address  without the language
     * @return array{Closure(Request, string): (ModulePage|Response|null), string}|null
     */
    public function find(string $address): ?array
    {
        [$path, $rest] = [...explode('/', trim($address, '/'), 2), ''];

        return isset($this->pages[$path]) ? [$this->pages[$path], $rest] : null;
    }
}
