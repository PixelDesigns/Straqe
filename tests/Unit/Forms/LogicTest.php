<?php

declare(strict_types=1);

use App\Forms\Logic\FormLogic;
use App\Forms\Logic\Formula;

/*
 * The samples the public page's script must give alike
 * (resources/js/forms/logic.test.ts reads the same file).
 */
$samples = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/fixtures/forms/logic.json'), true);

test('a formula gives the same as on the page', function (string $formula, array $values, float|int $result, bool $invalid): void {
    expect(Formula::parse($formula) === null)->toBe($invalid)
        ->and(Formula::calculate($formula, $values))->toEqualWithDelta((float) $result, 1e-9);
})->with(array_map(fn (array $sample): array => [$sample['formula'], $sample['values'], $sample['result'], $sample['invalid'] ?? false], $samples['formulas']));

test('a field shows when its conditions say so, as on the page', function (array $conditions, array $answers, bool $shows): void {
    expect(FormLogic::shows($conditions, $answers))->toBe($shows);
})->with(array_map(fn (array $sample): array => [$sample['conditions'], $sample['answers'], $sample['shows']], $samples['conditions']));

test('a formula names the fields it reads', function (): void {
    expect(Formula::references('{a} * 2 + max({b}, {a})'))->toBe(['a', 'b']);
});

test('the result is written the way the language writes numbers', function (): void {
    expect(FormLogic::format(152000, 0, '', ' Ft', 'hu'))->toBe("152\u{a0}000 Ft")
        ->and(FormLogic::format(1234.5, 2, '€', '', 'en'))->toBe('€1,234.50')
        ->and(FormLogic::format(1234.5, 1, '', ' €', 'de'))->toBe('1.234,5 €');
});
