<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Rendering\Pages\PageRenderer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** An entry as a visitor would see it, also before it is published. */
final readonly class PreviewController
{
    public function __invoke(ContentType $contentType, Entry $entry, PageRenderer $renderer): Response
    {
        // In the entry's own language: its menus, addresses and texts.
        app(Locales::class)->use($entry->locale);
        app()->setLocale($entry->locale);

        Gate::authorize($contentType->capability('view'));
        abort_unless($contentType->public, 404);

        return response($renderer->render($entry, $contentType, preview: true))
            ->header('X-Robots-Tag', 'noindex')
            ->header('Cache-Control', 'no-store');
    }
}
