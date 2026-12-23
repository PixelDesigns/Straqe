<?php

declare(strict_types=1);

use App\Builder\Rendering\TemplateEngine;

/*
 * The shared cases of tests/fixtures/builder-templates. The same file is run
 * by resources/js/builder/template.test.ts: both engines have to give these
 * bytes. The expected texts were written by the two Liquid libraries the
 * engines replaced (D-134).
 */
function templateSamples(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/../../fixtures/builder-templates/cases.json'), true, flags: JSON_THROW_ON_ERROR);
}

dataset('template cases', fn (): array => array_column(array_map(
    fn (array $case): array => ['name' => $case['name'], 'row' => [$case['template'], $case['expected']]],
    templateSamples()['cases'],
), 'row', 'name'));

dataset('broken templates', fn (): array => array_column(array_map(
    fn (array $case): array => ['name' => $case['name'], 'row' => [$case['template']]],
    templateSamples()['broken'],
), 'row', 'name'));

test('the engine gives the expected text', function (string $template, string $expected): void {
    $engine = new TemplateEngine;

    expect($engine->problem($template))->toBeNull()
        ->and($engine->render($template, templateSamples()['data']))->toBe($expected);
})->with('template cases');

test('a broken template is refused', function (string $template): void {
    $engine = new TemplateEngine;

    expect($engine->problem($template))->not->toBeNull()
        ->and(fn () => $engine->render($template, templateSamples()['data']))->toThrow(RuntimeException::class);
})->with('broken templates');

test('what a loop and assign set does not reach the next drawing', function (): void {
    $engine = new TemplateEngine;
    $template = '{% for item in list %}{% assign last = item %}{% endfor %}[{{ item }}][{{ last }}]';

    expect($engine->render($template, ['list' => ['a', 'b'], 'item' => 'kept']))->toBe('[kept][b]')
        ->and($engine->render($template, ['list' => []]))->toBe('[][]');
});

test('a template cannot run without end', function (): void {
    $engine = new TemplateEngine;
    $list = array_fill(0, 400, 'x');

    expect(fn () => $engine->render('{% for a in list %}{% for b in list %}.{% endfor %}{% endfor %}', ['list' => $list]))
        ->toThrow(RuntimeException::class, 'too many times')
        ->and(fn () => $engine->render('{% for a in list %}{{ big }}{% endfor %}', ['list' => $list, 'big' => str_repeat('x', 20_000)]))
        ->toThrow(RuntimeException::class, 'too much')
        // The counters start again with every drawing.
        ->and($engine->render('{% for a in list %}.{% endfor %}', ['list' => $list]))->toBe(str_repeat('.', 400));
});

test('every template of the built-in elements can be read', function (): void {
    $engine = new TemplateEngine;
    $files = [...glob(resource_path('builder/elements/*/template.liquid')) ?: [], ...glob(base_path('site.example/components/*/template.liquid')) ?: []];

    expect(count($files))->toBeGreaterThan(30);

    foreach ($files as $file) {
        expect($engine->problem((string) file_get_contents($file)))->toBeNull($file);
    }
});
