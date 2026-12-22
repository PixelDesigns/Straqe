<?php

declare(strict_types=1);

use App\Builder\Design\DesignCompiler;

/*
 * Shared samples of the design CSS, checked by resources/js/builder/design.test.ts
 * as well. UPDATE_BUILDER_FIXTURES=1 writes the expected files from this side.
 */
dataset('design samples', fn (): array => array_map(
    fn (string $file): string => basename($file, '.json'),
    glob(__DIR__.'/../../fixtures/builder-design/*.json') ?: [],
));

test('the server gives the expected design CSS', function (string $name): void {
    $folder = base_path('tests/fixtures/builder-design');
    /** @var array{design: array<string, mixed>, classes: list<array{id: string, name: string, style: mixed, css?: mixed}>, media: array<string, array{url: string}>} $sample */
    $sample = json_decode((string) file_get_contents("{$folder}/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
    $css = app(DesignCompiler::class)->compile($sample['design'], $sample['classes'], $sample['media']);

    if (getenv('UPDATE_BUILDER_FIXTURES') === '1') {
        file_put_contents("{$folder}/{$name}.css", $css);
    }

    expect($css)->toBe(file_get_contents("{$folder}/{$name}.css"));
})->with('design samples');
