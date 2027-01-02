<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Conditions\Visitor;
use App\Content\Locales;
use App\Core\System\Value;
use App\Rendering\Pages\BuilderPage;
use App\Rendering\Pages\PageHead;
use App\Rendering\Pages\PageRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** An element as it will stand in a text (D-175): a small page of its own, for the frame in the editor. */
final readonly class ElementPreviewController
{
    public function __invoke(Request $request, BuilderPage $pages, PageRenderer $renderer): JsonResponse
    {
        $input = $request->validate(['node' => ['required', 'array'], 'locale' => ['required', 'string', 'max:20']]);
        app(Locales::class)->use(Value::string($input['locale']));
        $page = app(Locales::class)->drawing(fn () => $pages->element(Value::array($input['node']), Visitor::nobody()));

        return response()->json(['html' => $page === null || $page->main === '' ? '' : app(Locales::class)->drawing(fn (): string => $renderer->layout($page, new PageHead(''), tracking: false))]);
    }
}
