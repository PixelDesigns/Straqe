<?php

declare(strict_types=1);

namespace App\Content\Embeds;

use Illuminate\Http\Request;

/**
 * Something a module lets the pages show, drawn by its own code: a form of
 * the Forms module. The builder only knows this face, so the modules stay
 * apart (spec 5.5).
 */
interface EmbedSource
{
    /** @return list<array{id: string, name: string}> what can be picked, by name */
    public function options(): array;

    /** The HTML of one, as the visitor gets it now (EmbedStates: after a send). */
    public function render(string $id): string;

    /** A visitor sent one in (a form): what to answer. */
    public function submit(string $id, Request $request): EmbedResult;
}
