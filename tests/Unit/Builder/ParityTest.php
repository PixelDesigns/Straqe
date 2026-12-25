<?php

declare(strict_types=1);

use App\Builder\Rendering\BlockRenderer;
use App\Builder\Rendering\RenderContext;
use App\Builder\Rendering\ShownPage;
use App\Builder\Styles\StyleCompiler;

/*
 * The shared samples of tests/fixtures/builder. The same files are checked by
 * resources/js/builder/parity.test.ts: both sides have to give these bytes.
 * UPDATE_BUILDER_FIXTURES=1 writes the expected files from this side.
 */
dataset('builder samples', fn (): array => array_map(
    fn (string $file): string => basename($file, '.json'),
    glob(__DIR__.'/../../fixtures/builder/*.json') ?: [],
));

test('the server gives the expected HTML and CSS', function (string $name): void {
    $folder = base_path('tests/fixtures/builder');
    /** @var array{tree: list<array<string, mixed>>, media: array<string, array{url: string, alt: string, width: int|null, height: int|null, srcset: string}>, classes?: array<string, string>, sections?: array<string, list<array<string, mixed>>>, data?: array<string, array{kind: string, value: string}>, queries?: array<string, array{items: list<array<string, array{kind: string, value: string}>>, empty: bool, links: list<array{label: string, url: string, current: bool}>, label: string}>, menus?: array<string, string>, embeds?: array<string, string>, prefix?: string, languages?: string, social?: string, breadcrumbs?: string, sets?: array<string, list<string>>, share?: array{url: string, title: string}, locale?: string, now?: string} $sample */
    $sample = json_decode((string) file_get_contents("{$folder}/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
    $html = app(BlockRenderer::class)->render($sample['tree'], new RenderContext($sample['media'], classes: $sample['classes'] ?? [], sections: $sample['sections'] ?? [], data: $sample['data'] ?? [], queries: $sample['queries'] ?? [], menus: $sample['menus'] ?? [], embeds: $sample['embeds'] ?? [], prefix: $sample['prefix'] ?? '', languages: $sample['languages'] ?? '', social: $sample['social'] ?? '', share: $sample['share'] ?? ['url' => '', 'title' => ''], locale: $sample['locale'] ?? '', now: $sample['now'] ?? '', breadcrumbs: $sample['breadcrumbs'] ?? '', sets: $sample['sets'] ?? [], page: new ShownPage(...($sample['page'] ?? []))));
    $css = app(StyleCompiler::class)->compile($sample['tree'], $sample['media'], $sample['sections'] ?? []);

    if (getenv('UPDATE_BUILDER_FIXTURES') === '1') {
        file_put_contents("{$folder}/{$name}.html", $html);
        file_put_contents("{$folder}/{$name}.css", $css);
    }

    expect($html)->toBe(file_get_contents("{$folder}/{$name}.html"))
        ->and($css)->toBe(file_get_contents("{$folder}/{$name}.css"));
})->with('builder samples');
