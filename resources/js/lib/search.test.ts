import { expect, test } from 'vite-plus/test';
import { matches } from './search';

test.each([
    ['Webhely Alapbeállítások', 'beallit', true],
    ['Webhely Felhasználók', 'web felh', true],
    ['Tevékenységnapló', 'NAPLÓ', true],
    ['Kezdőlap', '', true],
    ['Kezdőlap', 'napló', false],
])('%s / %s', (text, query, expected) => {
    expect(matches(text, query)).toBe(expected);
});
