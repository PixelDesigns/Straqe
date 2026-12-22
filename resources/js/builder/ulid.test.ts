import { expect, test } from 'vite-plus/test';
import { ulid } from './ulid';

test('ulids look like the ones of the server and sort by time', () => {
    const first = ulid(1_700_000_000_000);
    const later = ulid(1_700_000_000_001);

    expect(first).toMatch(/^[0-9a-hjkmnp-tv-z]{26}$/);
    expect(first.slice(0, 10) < later.slice(0, 10)).toBe(true);
    expect(ulid(0, (bytes) => bytes)).toBe('00000000000000000000000000');
});
