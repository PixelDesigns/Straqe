import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { describe, expect, test } from 'vite-plus/test';

/* The public page's form logic (resources/forms/logic.cjs), against the samples the server runs too. */
type Logic = {
    parse: (formula: string) => unknown;
    calculate: (formula: string, values: Record<string, number>) => number;
    shows: (conditions: unknown, answers: Record<string, unknown>) => boolean;
};
const logic = createRequire(import.meta.url)('../../forms/logic.cjs') as Logic;
const samples = JSON.parse(
    readFileSync(
        new URL('../../../tests/fixtures/forms/logic.json', import.meta.url),
        'utf8',
    ),
) as {
    formulas: {
        formula: string;
        values: Record<string, number>;
        result: number;
        invalid?: boolean;
    }[];
    conditions: {
        conditions: unknown;
        answers: Record<string, unknown>;
        shows: boolean;
    }[];
};

describe('formulas', () => {
    test.each(samples.formulas)('$formula', (sample) => {
        expect(logic.parse(sample.formula) === null).toBe(
            sample.invalid ?? false,
        );
        expect(logic.calculate(sample.formula, sample.values)).toBeCloseTo(
            sample.result,
            9,
        );
    });
});

describe('conditions', () => {
    test.each(samples.conditions)('%#', (sample) => {
        expect(logic.shows(sample.conditions, sample.answers)).toBe(
            sample.shows,
        );
    });
});
