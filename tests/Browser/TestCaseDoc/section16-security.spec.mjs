import { test, expect } from '@playwright/test';

test('TC-SEC-009', async ({ request }) => {
    const res = await request.post('/logout');
    expect(res.status()).toBe(419);
});
