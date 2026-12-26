import { expect, test } from 'vite-plus/test';
import samples from '../../builder/chart-samples.json';
import { swapSample, tableCells, tablePoints } from './chartTable';

test('cells pasted from a spreadsheet become rows, without the heading', () => {
    expect(
        tablePoints(
            'Név\tÉrték\tVége\r\nLanding\t5\t\r\nWebshop\t1 250,5\t30\r\n',
            'hu',
        ),
    ).toEqual([
        { label: 'Landing', value: '5' },
        { label: 'Webshop', value: '1250.5', to: '30' },
    ]);
    // Without a heading every row stays.
    expect(tablePoints('a\t1\nb\t2', 'hu')).toHaveLength(2);
});

test('a CSV file is read with its own delimiter and quotes', () => {
    expect(tableCells('\ufeffa;"b;c";"d ""e"""\n\n1;2;3')).toEqual([
        ['a', 'b;c', 'd "e"'],
        ['1', '2', '3'],
    ]);
    expect(tablePoints('Name,Value,,Text\n"A, B",3.5,,about 3', 'en')).toEqual([
        { label: 'A, B', value: '3.5', text: 'about 3' },
    ]);
});

test('an untouched sample follows the kind, typed rows stay', () => {
    const settings: Record<string, unknown> = structuredClone({
        kind: 'bars',
        ...samples.bars.hu.settings,
        points: samples.bars.hu.points,
    });
    swapSample(settings, 'compare', 'hu');
    expect(settings).toEqual({
        kind: 'bars',
        ...samples.compare.hu.settings,
        points: samples.compare.hu.points,
    });

    const own = { points: [{ label: 'Saját', value: '1' }], unit: 'db' };
    swapSample(own, 'ring', 'hu');
    expect(own).toEqual({
        points: [{ label: 'Saját', value: '1' }],
        unit: 'db',
    });
});
