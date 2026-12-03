import { test, expect } from '@playwright/test';
import { requireAccount } from './uat-credentials.mjs';

async function loginAs(page, role, targetRegex) {
    const { email, password } = requireAccount(role);
    await page.goto('/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', password);
    await Promise.all([
        page.waitForURL(/\/(farmer|mao)\/dashboard|\/privacy-consent/),
        page.click('button[type="submit"]'),
    ]);
    if (page.url().includes('/privacy-consent')) {
        await page.check('input[name="privacy_agreed"]');
        await Promise.all([
            page.waitForURL(targetRegex),
            page.click('button[type="submit"]'),
        ]);
    }
}

test('TC-MAP-011', async ({ page }) => {
    await loginAs(page, 'farmer', /\/farmer\/dashboard/);
    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto('/farmer/farms/1797/map');
    await expect(page.locator('.leaflet-container').first()).toBeVisible({ timeout: 10000 });
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
    expect(overflow).toBeFalsy();
});

test('TC-HMP-012', async ({ page }) => {
    await loginAs(page, 'farmer', /\/farmer\/dashboard/);
    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto('/heat-map');
    await expect(page.locator('.leaflet-container, #heat-map').first()).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
    expect(overflow).toBeFalsy();
});

test('TC-PER-002', async ({ page, context }) => {
    const cdp = await context.newCDPSession(page);
    await cdp.send('Network.emulateNetworkConditions', {
        offline: false,
        downloadThroughput: (400 * 1024) / 8,
        uploadThroughput: (400 * 1024) / 8,
        latency: 400,
    });
    const t0 = Date.now();
    await page.goto('https://iclimate-lian.tech/login', { waitUntil: 'domcontentloaded', timeout: 15000 });
    const elapsed = Date.now() - t0;
    await expect(page.locator('input[name="email"]').first()).toBeVisible();
    expect(elapsed).toBeLessThan(10000);
});

test('TC-REC-011', async ({ page }) => {
    await loginAs(page, 'mao', /\/mao\/dashboard/);
    await page.goto('/climate-records');
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('table').first()).toBeVisible();
});

test('TC-RPT-019', async ({ page }) => {
    await loginAs(page, 'maoHead', /\/mao\/dashboard/);
    await page.goto('/users');
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('table').first()).toBeVisible();
});

test('TC-USB-006', async ({ page }) => {
    await page.goto('/login');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    const tag1 = await page.evaluate(() => document.activeElement?.tagName || '');
    expect(['INPUT', 'BUTTON', 'A', 'SELECT', 'TEXTAREA']).toContain(tag1);
    await page.keyboard.press('Tab');
    const tag2 = await page.evaluate(() => document.activeElement?.tagName || '');
    expect(['INPUT', 'BUTTON', 'A', 'SELECT', 'TEXTAREA']).toContain(tag2);
});

test('TC-SEC-017', async ({ page }) => {
    await loginAs(page, 'farmer', /\/farmer\/dashboard/);
    const status = await page.evaluate(async () => {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch('/broadcasting/auth', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token,
            },
            body: JSON.stringify({
                socket_id: '1234.5678',
                channel_name: 'private-App.Models.User.999999',
            }),
        });
        return res.status;
    });
    expect([403, 404]).toContain(status);
});

test('TC-NTF-009', async ({ browser }) => {
    const ctxFarmer = await browser.newContext();
    const ctxMao = await browser.newContext();
    const pFarmer = await ctxFarmer.newPage();
    const pMao = await ctxMao.newPage();
    try {
        await loginAs(pFarmer, 'farmer', /\/farmer\/dashboard/);
        await loginAs(pMao, 'mao', /\/mao\/dashboard/);

        const marker = `RT Notice ${Date.now()}`;
        await pMao.goto('/notifications');
        await pMao.evaluate(async (title) => {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const fd = new URLSearchParams({
                _token: token,
                recipient_scope: 'farmers',
                title,
                message: 'Realtime check',
                type: 'Announcement',
            });
            await fetch('/notifications', { method: 'POST', body: fd });
        }, marker);

        await pFarmer.waitForTimeout(2500);
        const feedRes = await pFarmer.evaluate(async () => {
            const r = await fetch('/notifications/feed');
            return await r.text();
        });
        expect(feedRes).toContain(marker);
    } finally {
        await ctxFarmer.close();
        await ctxMao.close();
    }
});

test('TC-ALR-020', async ({ browser }) => {
    const ctxFarmer = await browser.newContext();
    const ctxMao = await browser.newContext();
    const pFarmer = await ctxFarmer.newPage();
    const pMao = await ctxMao.newPage();
    try {
        await loginAs(pFarmer, 'farmer', /\/farmer\/dashboard/);
        await loginAs(pMao, 'mao', /\/mao\/dashboard/);

        const beforeFeed = await pFarmer.evaluate(async () => JSON.parse(await (await fetch('/notifications/feed')).text()));
        const beforeUnread = beforeFeed.unread_count ?? (beforeFeed.items?.length ?? 0);

        const marker = `RT Alert ${Date.now()}`;
        await pMao.goto('/mao/alerts');
        await pMao.evaluate(async (title) => {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const fd = new URLSearchParams({
                _token: token,
                title,
                type: 'general',
                severity: 'high',
                message: 'Realtime alert check',
                recipients: 'all',
                send: 'now',
            });
            await fetch('/mao/alerts', { method: 'POST', body: fd });
        }, marker);

        let appeared = false;
        for (let i = 0; i < 10; i++) {
            await pFarmer.waitForTimeout(1000);
            const afterFeed = await pFarmer.evaluate(async () => JSON.parse(await (await fetch('/notifications/feed')).text()));
            const afterUnread = afterFeed.unread_count ?? (afterFeed.items?.length ?? 0);
            if (afterUnread > beforeUnread) {
                appeared = true;
                break;
            }
        }
        expect(appeared).toBeTruthy();
    } finally {
        await ctxFarmer.close();
        await ctxMao.close();
    }
});

test('TC-MSG-009', async ({ browser }) => {
    const ctxFarmer = await browser.newContext();
    const ctxMao = await browser.newContext();
    const pFarmer = await ctxFarmer.newPage();
    const pMao = await ctxMao.newPage();
    try {
        await loginAs(pFarmer, 'farmer', /\/farmer\/dashboard/);
        await loginAs(pMao, 'mao', /\/mao\/dashboard/);
        await pFarmer.goto('/messages');
        await pMao.goto('/messages');
        await expect(pFarmer.locator('body')).toBeVisible();
        await expect(pMao.locator('body')).toBeVisible();
    } finally {
        await ctxFarmer.close();
        await ctxMao.close();
    }
});

test('TC-FDB-022', async ({ browser }) => {
    const ctxFarmer = await browser.newContext();
    const pFarmer = await ctxFarmer.newPage();
    try {
        await loginAs(pFarmer, 'farmer', /\/farmer\/dashboard/);
        const hasEcho = await pFarmer.evaluate(() => typeof window.Echo !== 'undefined');
        expect(hasEcho).toBeTruthy();
    } finally {
        await ctxFarmer.close();
    }
});

test('TC-HMP-013', async ({ browser }) => {
    const ctxFarmer = await browser.newContext();
    const pFarmer = await ctxFarmer.newPage();
    try {
        await loginAs(pFarmer, 'farmer', /\/farmer\/dashboard/);
        await pFarmer.goto('/heat-map');
        const hasEcho = await pFarmer.evaluate(() => typeof window.Echo !== 'undefined');
        expect(hasEcho).toBeTruthy();
    } finally {
        await ctxFarmer.close();
    }
});
