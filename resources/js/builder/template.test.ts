import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from 'vite-plus/test';
import { renderTemplate, templateProblem } from './template';

/*
 * The shared cases of tests/fixtures/builder-templates: the browser's engine
 * has to give the same bytes as the server's (tests/Unit/Builder/TemplateEngineTest.php).
 */
const samples = JSON.parse(
    readFileSync(
        resolve(
            __dirname,
            '../../../tests/fixtures/builder-templates/cases.json',
        ),
        'utf8',
    ),
) as {
    data: Record<string, unknown>;
    cases: { name: string; template: string; expected: string }[];
    broken: { name: string; template: string }[];
};

test.each(samples.cases)('template: $name', ({ template, expected }) => {
    expect(templateProblem(template)).toBeNull();
    expect(renderTemplate(template, samples.data)).toBe(expected);
});

test.each(samples.broken)('refused: $name', ({ template }) => {
    expect(templateProblem(template)).not.toBeNull();
    expect(() => renderTemplate(template, samples.data)).toThrow();
});

test('the data given is left as it was', () => {
    const data = { list: ['a', 'b'], item: 'kept' };

    expect(
        renderTemplate(
            '{% for item in list %}{% assign last = item %}{% endfor %}{{ item }}{{ last }}',
            data,
        ),
    ).toBe('keptb');
    expect(data).toEqual({ list: ['a', 'b'], item: 'kept' });
});

test('a template cannot run without end', () => {
    const list = Array.from({ length: 400 }, () => 'x');
    const nested =
        '{% for a in list %}{% for b in list %}.{% endfor %}{% endfor %}';

    expect(() => renderTemplate(nested, { list })).toThrow('too many times');
    expect(() =>
        renderTemplate('{% for a in list %}{{ big }}{% endfor %}', {
            list,
            big: 'x'.repeat(20_000),
        }),
    ).toThrow('too much');
});

test('names of the prototype are not values', () => {
    expect(
        renderTemplate(
            '[{{ constructor }}][{{ s.toString }}][{{ s.__proto__ }}]',
            {
                s: { a: 1 },
            },
        ),
    ).toBe('[][][]');
});
