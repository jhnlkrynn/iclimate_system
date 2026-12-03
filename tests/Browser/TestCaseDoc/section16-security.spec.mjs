import { test, expect } from '@playwright/test';

test('TC-SEC-009', async ({ request }) => {
    const res = await request.post('/logout');
    expect(res.status()).toBe(419);
});

test('TC-SEC-014', async ({ page }) => {
    const res = await page.goto('/login');
    const csp = res.headers()['content-security-policy'] || '';
    expect(csp.length).toBeGreaterThan(10);

    let blocked = false;
    page.on('console', (msg) => {
        if (msg.text().toLowerCase().includes('content security policy') || msg.text().toLowerCase().includes('refused to execute')) {
            blocked = true;
        }
    });
    await page.evaluate(() => {
        const s = document.createElement('script');
        s.textContent = 'window.__cspInjected = true;';
        document.body.appendChild(s);
    }).catch(() => { blocked = true; });
    const executed = await page.evaluate(() => Boolean(window.__cspInjected));
    expect(executed).toBeFalsy();
    expect(csp.includes("script-src") || blocked).toBeTruthy();
});
