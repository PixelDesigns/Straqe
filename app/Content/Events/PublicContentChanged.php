<?php

declare(strict_types=1);

namespace App\Content\Events;

/**
 * A module changed something visitors see that is not an entry or a term
 * (an approved comment): the stored pages have to go. The modules cannot
 * know the page cache (Rendering), so they say it this way.
 */
final readonly class PublicContentChanged {}
