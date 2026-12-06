// Live updates with Reverb running (SQA 2026-12-05: TC-MSG-001, TC-NTF-009). Runs only when the server was started
// with PLAYWRIGHT_REVERB=1 (tests/Browser/serve.mjs then starts Reverb too); otherwise skipped, since without a
// live connection the pages fall back to polling and "without reload within seconds" cannot be checked.
import { test, expect } from '@playwright/test';

test.skip(process.env.PLAYWRIGHT_REVERB !== '1', 'needs PLAYWRIGHT_REVERB=1 (Reverb running)');
test.describe.configure({ mode: 'serial' });
// Signing two roles in and opening their dashboards (which read the weather) takes most of the default 30 s.
test.setTimeout(90_000);

async function login(page, email, destination) {
    await page.goto('/');
    await page.locator('#login-email').fill(email);
    await page.locator('#login-password').fill('password');
    await page.locator('[data-login-form] button[type="submit"]').click();
    await page.waitForURL(`**/${destination}/dashboard`);
}

/** The page is not reloaded while we wait: a flag set now must still be there afterwards. */
const markPage = (page) => page.evaluate(() => { window.__noReload = true; });
const stillSamePage = async (page) => expect(await page.evaluate(() => window.__noReload === true)).toBe(true);
const liveConnected = (page) => page.waitForFunction(() => window.iClimateRealtime?.state === 'connected', null, { timeout: 15000 });

async function post(page, url, fields) {
    return page.evaluate(async ({ url, fields }) => {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, body: new URLSearchParams({ _token: token, ...fields }) });
        return { status: res.status, url: res.url, body: await res.text() };
    }, { url, fields });
}

test('TC-MSG-001 a farmer message reaches the MAO messages page live, in the list and in the open conversation', async ({ browser }, info) => {
    test.skip(info.project.name !== 'desktop-1280', 'one viewport is enough');
    const maoCtx = await browser.newContext();
    const farmerCtx = await browser.newContext();
    const mao = await maoCtx.newPage();
    const farmer = await farmerCtx.newPage();
    try {
        await login(mao, 'mao@browser.test', 'mao');
        await login(farmer, 'farmer@browser.test', 'farmer');
        const maoId = await mao.evaluate(() => Number(document.body.dataset.userId));

        await mao.goto('/messages');
        await liveConnected(mao);
        await markPage(mao);

        // New conversation: the farmer writes first.
        const first = `Live check ${Date.now()}`;
        await farmer.goto('/messages');
        const sent = await post(farmer, '/messages', { recipient_id: String(maoId), body: first });
        expect(sent.status).toBe(200);
        const conversationId = Number((sent.url.match(/messages\/(\d+)/) || [])[1]);
        expect(conversationId).toBeGreaterThan(0);

        await expect(mao.locator('[data-recent-list]')).toContainText(first, { timeout: 8000 });
        await stillSamePage(mao);

        // The MAO opens it; the farmer's next message appears in the open conversation.
        await mao.goto(`/messages/${conversationId}`);
        await liveConnected(mao);
        await markPage(mao);
        const second = `Second live ${Date.now()}`;
        const reply = await post(farmer, `/messages/${conversationId}`, { body: second });
        expect(reply.status).toBe(200);
        const started = Date.now();
        await expect(mao.locator('#chatWindow, .chat-window').first()).toContainText(second, { timeout: 8000 });
        info.annotations.push({ type: 'delay_ms', description: String(Date.now() - started) });
        await stillSamePage(mao);
    } finally {
        await maoCtx.close();
        await farmerCtx.close();
    }
});

test('TC-NTF-009 a notification sent while the farmer page is open shows a pop-up without reload', async ({ browser }, info) => {
    test.skip(info.project.name !== 'desktop-1280', 'one viewport is enough');
    const maoCtx = await browser.newContext();
    const farmerCtx = await browser.newContext();
    const mao = await maoCtx.newPage();
    const farmer = await farmerCtx.newPage();
    try {
        await login(mao, 'mao@browser.test', 'mao');
        await login(farmer, 'farmer@browser.test', 'farmer');
        const farmerId = await farmer.evaluate(() => Number(document.body.dataset.userId));
        await liveConnected(farmer);
        await markPage(farmer);
        const before = await farmer.locator('[data-ic-notif-badge]').first().textContent().catch(() => '');

        const title = `Live notice ${Date.now()}`;
        await mao.goto('/notifications');
        const sent = await post(mao, '/notifications', { recipient_scope: 'specific', user_id: String(farmerId), title, message: 'Real-time pop-up check', type: 'Announcement', category: 'general' });
        expect(sent.status).toBe(200);

        const popup = farmer.locator('.ic-live-notif').filter({ hasText: title });
        await expect(popup).toBeVisible({ timeout: 8000 });
        await expect(popup).toContainText('New notification');
        await expect(popup.locator('a.ic-live-notif-link')).toHaveAttribute('href', /\/notifications/);
        const after = await farmer.locator('[data-ic-notif-badge]').first().textContent().catch(() => '');
        expect(after).not.toBe(before);
        await stillSamePage(farmer);

        await popup.locator('.ic-live-notif-close').click();
        await expect(popup).toHaveCount(0);
    } finally {
        await maoCtx.close();
        await farmerCtx.close();
    }
});
