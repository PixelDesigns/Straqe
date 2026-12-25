import { describe, expect, it } from 'vitest';
import {
    countCombinations,
    newVariant,
    rebuildVariants,
    shortId,
    type ShopOption,
} from './variants';

const option = (id: string, ...values: string[]): ShopOption => ({
    id,
    name: id,
    look: 'list',
    values: values.map((value) => ({
        id: value,
        name: value,
        color: null,
        image: null,
    })),
});
const simple = { ...newVariant(), id: '1', price: '100', sku: 'A', stock: 4 };

describe('variants', () => {
    it('gives the simple product to the first value', () => {
        const rows = rebuildVariants([option('size', 's', 'l')], [simple]);

        expect(rows.map((row) => [row.id, row.values, row.stock])).toEqual([
            ['1', ['s'], 4],
            [null, ['l'], 0],
        ]);
        expect(rows[1]).toMatchObject({ price: '100', sku: null });
    });

    it('keeps every variant when a value or an option comes', () => {
        const two = [
            { ...simple, values: ['s'] },
            { ...simple, id: '2', values: ['l'] },
        ];

        expect(
            rebuildVariants([option('size', 'm', 's', 'l')], two).map(
                (row) => row.id,
            ),
        ).toEqual([null, '1', '2']);
        expect(
            rebuildVariants(
                [option('size', 's', 'l'), option('color', 'red', 'blue')],
                two,
            ).map((row) => [row.id, row.values.join()]),
        ).toEqual([
            ['1', 's,red'],
            [null, 's,blue'],
            ['2', 'l,red'],
            [null, 'l,blue'],
        ]);
    });

    it('keeps the first of each when an option goes', () => {
        const four = ['s,red', 's,blue', 'l,red', 'l,blue'].map(
            (values, index) => ({
                ...simple,
                id: String(index),
                values: values.split(','),
            }),
        );

        expect(
            rebuildVariants([option('size', 's', 'l')], four).map(
                (row) => row.id,
            ),
        ).toEqual(['0', '2']);
        expect(rebuildVariants([], four).map((row) => row.id)).toEqual(['0']);
        // Removing a value takes its variants with it.
        expect(
            rebuildVariants(
                [option('size', 'l'), option('color', 'red', 'blue')],
                four,
            ).map((row) => row.id),
        ).toEqual(['2', '3']);
    });

    it('follows the order of the options', () => {
        const rows = rebuildVariants(
            [option('color', 'red'), option('size', 's')],
            [{ ...simple, values: ['s', 'red'] }],
        );

        expect(rows).toMatchObject([{ id: '1', values: ['red', 's'] }]);
    });

    it('counts the combinations and makes short ids', () => {
        expect(
            countCombinations([
                option('a', '1', '2'),
                option('b'),
                option('c', '3', '4', '5'),
            ]),
        ).toBe(6);
        expect(shortId()).toMatch(/^[a-z0-9]{6}$/);
    });
});
