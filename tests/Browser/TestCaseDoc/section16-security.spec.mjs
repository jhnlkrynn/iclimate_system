import { test, expect } from '@playwright/test';

test('TC-SEC-009', async ({ request }) => {
    const res = await request.post('/logout');
    expect(res.status()).toBe(419);
});

test('TC-SEC-014', async ({ page }) => {
    let blocked = false;
    page.on('console', (msg) => {
        if (msg.text().toLowerCase().includes('content security policy') || msg.text().toLowerCase().includes('refused to execute')) {
            blocked = true;
        }
    });
    await page.route('**/login', async (route) => {
        const response = await route.fetch();
        const body = (await response.text()).replace('</body>', '<script>window.__cspInjected = true;</script></body>');
        await route.fulfill({ response, body });
    });

    const res = await page.goto('/login');
    const csp = res.headers()['content-security-policy'] || '';
    expect(csp.length).toBeGreaterThan(10);

    const executed = await page.evaluate(() => Boolean(window.__cspInjected));
    expect(executed).toBeFalsy();
    const scriptSrc = csp.split(';').map((d) => d.trim()).find((d) => d.startsWith('script-src ')) || '';
    expect(scriptSrc).toContain('nonce-');
    expect(scriptSrc).not.toContain("'unsafe-inline'");
    expect(blocked).toBeTruthy();
});
