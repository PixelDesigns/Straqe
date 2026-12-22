import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { grossOf, netOf, parseAmount, showAmount } from './price';

const fixtures = JSON.parse(
    readFileSync(
        new URL('../../../tests/fixtures/shop/prices.json', import.meta.url),
        'utf8',
    ),
) as {
    gross: { net: string; rate: number; currency: string; gross: string }[];
    net: { gross: string; rate: number; net: string }[];
};

describe('prices', () => {
    it.each(fixtures.gross)(
        '$net + $rate = $gross $currency, as in PHP',
        ({ net, rate, currency, gross }) => {
            expect(grossOf(net, rate, currency)).toBe(gross);
        },
    );

    it.each(fixtures.net)(
        '$gross - $rate = $net, as in PHP',
        ({ gross, rate, net }) => {
            expect(netOf(gross, rate)).toBe(net);
        },
    );

    it.each([
        ['9 990', '9990'],
        ['9.990', '9990'],
        ['1.234.567', '1234567'],
        ['1.234,5', '1234.5'],
        ['12,50', '12.5'],
        ['7866.1417', '7866.1417'],
        ['0.125', '0.125'],
        ['12 Ft', null],
        ['-5', null],
        ['', null],
    ])('reads "%s" as %s', (text, amount) => {
        expect(parseAmount(text)).toBe(amount);
    });

    it('reads back what it shows', () => {
        expect(showAmount('1234567.5')).toBe('1\u00a0234\u00a0567,5');
        expect(parseAmount(showAmount('1234567.5'))).toBe('1234567.5');
    });
});
