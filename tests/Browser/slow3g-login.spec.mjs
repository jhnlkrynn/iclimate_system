// SQA 2026-12-05 (TC-PER-002): main content is usable within 10 s on Chrome DevTools' "Slow 3G" preset
// (2,000 ms latency, 400 kbit/s down and up), with an empty cache: the sign-in page, the Rice Farmer dashboard and the
// MAO Staff dashboard (the three pages the 2026-12-05 run measured).
// It measures the server it is pointed at (PLAYWRIGHT_PORT): the deployed site's own speed also depends on its
// hosting, TLS, compression and CDN, so the result for https://iclimate-lian.tech is measured there, not here.
import { test, expect } from '@playwright/test';

const SLOW_3G = { offline: false, latency: 2000, downloadThroughput: (400 * 1000) / 8, uploadThroughput: (400 * 1000) / 8 };

async function throttle(page, context) {
    const cdp = await context.newCDPSession(page);
    await cdp.send('Network.enable');
    await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
    await cdp.send('Network.emulateNetworkConditions', SLOW_3G);
    return cdp;
}

async function report(page, label) {
    const resources = await page.evaluate(() => performance.getEntriesByType('resource')
        .map((entry) => ({ name: entry.name.replace(location.origin, ''), kb: Math.round(entry.transferSize / 1024), type: entry.initiatorType, ms: Math.round(entry.responseEnd) }))
        .sort((a, b) => b.kb - a.kb));
    const nav = await page.evaluate(() => { const n = performance.getEntriesByType('navigation')[0]; return { kb: Math.round(n.transferSize / 1024), dcl: Math.round(n.domContentLoadedEventEnd) }; });
    console.log(`PER-002 ${label}: document ${nav.kb} KB, DOMContentLoaded ${nav.dcl} ms; ${resources.length} resources, ${resources.reduce((sum, r) => sum + r.kb, 0)} KB`);
    for (const r of resources.slice(0, 12)) console.log(`  ${r.kb} KB  ${r.type}  done ${r.ms} ms  ${r.name}`);
}

async function signIn(page, email) {
    await page.goto('/login');
    await page.locator('#login-email').fill(email);
    await page.locator('#login-password').fill('password');
    await Promise.all([page.waitForURL((url) => !url.hash.includes('login') && !url.pathname.endsWith('/login'), { timeout: 30_000 }), page.locator('[data-login-form] button[type=submit]').click()]);
}

test('TC-PER-002 the sign-in form is usable within 10 s on Slow 3G', async ({ page, context }) => {
    test.setTimeout(180_000);
    await throttle(page, context);

    const started = Date.now();
    await page.goto('/login', { waitUntil: 'domcontentloaded', timeout: 60_000 });
    await expect(page.locator('#login-email')).toBeVisible({ timeout: 60_000 });
    await expect(page.locator('#login-email')).toBeEditable();
    await expect(page.locator('[data-login-form] button[type=submit]')).toBeEnabled();
    const usable = Date.now() - started;
    console.log(`PER-002 sign-in form usable ${usable} ms`);
    await report(page, '/login');

    expect(usable).toBeLessThanOrEqual(10_000);
});

for (const [label, email, url] of [['Rice Farmer dashboard', 'farmer@browser.test', '/farmer/dashboard'], ['MAO Staff dashboard', 'mao@browser.test', '/mao/dashboard']]) {
    test(`TC-PER-002 the ${label} main content is usable within 10 s on Slow 3G`, async ({ page, context }) => {
        test.setTimeout(240_000);
        await signIn(page, email);           // signed in at full speed; the page itself is loaded on Slow 3G
        await throttle(page, context);

        const started = Date.now();
        await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 120_000 });
        const domReady = Date.now() - started;
        await expect(page.locator('main h1, main [role=heading][aria-level="1"]').first()).toBeVisible({ timeout: 120_000 });
        const usable = Date.now() - started;
        console.log(`PER-002 ${label}: DOMContentLoaded ${domReady} ms, main heading visible ${usable} ms`);
        await report(page, url);

        expect(Math.max(domReady, usable)).toBeLessThanOrEqual(10_000);
    });
}
