<?php

declare(strict_types=1);

namespace App\Content\Views;

use Closure;

/** The views the modules bring, by content type. */
final class TypeViews
{
    /** @var array<string, TypeView|Closure(): TypeView> */
    private array $views = [];

    /** @param Closure(): TypeView $view */
    public function add(string $type, Closure $view): void
    {
        $this->views[$type] = $view;
    }

    public function of(string $type): ?TypeView
    {
        $view = $this->views[$type] ?? null;

        return $view instanceof Closure ? $this->views[$type] = $view() : $view;
    }

    /**
     * Of a list: only when it lists nothing else.
     *
     * @param  list<string>  $types
     */
    public function ofList(array $types): ?TypeView
    {
        return count($types) === 1 ? $this->of($types[0]) : null;
    }
}
