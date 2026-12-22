import { expect, test } from 'vite-plus/test';
import { joinAdminUrl } from './urls';

test.each([
    ['admin', '', '/admin'],
    ['admin', 'login', '/admin/login'],
    ['/titkos/ajto/', '/login', '/titkos/ajto/login'],
])('joins %s and %s', (base, path, expected) => {
    expect(joinAdminUrl(base, path)).toBe(expected);
});
