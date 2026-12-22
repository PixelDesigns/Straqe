<?php

declare(strict_types=1);

namespace App\Content\Embeds;

/**
 * An embed that only shows on its own page (the cart): the builder's canvas
 * draws it from sample data, the public pages never do.
 */
interface PreviewableEmbed
{
    /** The HTML with made-up data, for the canvas. */
    public function preview(string $id): string;
}
