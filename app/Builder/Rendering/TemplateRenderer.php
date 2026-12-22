<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/** The template engine behind its own interface, so it can be replaced (spec 8.1). */
interface TemplateRenderer
{
    /** @param array<string, mixed> $data already escaped */
    public function render(string $template, array $data): string;

    /** Why a template cannot be used (a syntax error), or null. */
    public function problem(string $template): ?string;
}
