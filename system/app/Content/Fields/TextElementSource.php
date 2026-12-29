<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Core\Models\User;
use Closure;

/** Who knows the elements that can stand in a written text: the builder (D-175). */
interface TextElementSource
{
    /** Whether the user may put elements into a text and set them. */
    public function allows(User $user): bool;

    /**
     * What is wrong with an element sent by the browser, for the editor.
     *
     * @param  array<mixed>  $node
     */
    public function problem(array $node): ?string;

    /**
     * The element in its stored form, or null when it has no place in a text.
     *
     * @param  array<mixed>  $node
     * @return array<string, mixed>|null
     */
    public function clean(array $node): ?array;

    /**
     * @param  array<mixed>  $node
     * @return list<string>
     */
    public function mediaIds(array $node): array;

    /**
     * Shows every text of the element, and puts back what it gets.
     *
     * @param  array<mixed>  $node
     * @param  Closure(string, bool): string  $visit  the text, and whether it is HTML
     * @return array<mixed>
     */
    public function texts(array $node, Closure $visit): array;
}
