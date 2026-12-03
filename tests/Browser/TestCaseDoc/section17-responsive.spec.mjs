import { test, expect } from '@playwright/test';
import { requireAccount } from './uat-credentials.mjs';

async function loginFarmer(page) {
    const { email, password } = requireAccount('farmer');
    await page.goto('/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', password);
    await Promise.all([
        page.waitForURL(/\/farmer\/dashboard|\/privacy-consent/),
        page.click('button[type="submit"]'),
    ]);
    if (page.url().includes('/privacy-consent')) {
        await page.check('input[name="privacy_agreed"]');
        await Promise.all([
            page.waitForURL(/\/farmer\/dashboard/),
            page.click('button[type="submit"]'),
        ]);
    }
}

test('TC-PER-001', async ({ page }) => {
    const t0 = Date.now();
    await page.goto('/login');
    expect(Date.now() - t0).toBeLessThan(3000);
    await loginFarmer(page);
    const tDash = Date.now();
    await page.goto('/farmer/dashboard');
    expect(Date.now() - tDash).toBeLessThan(3000);
});

test('TC-PER-007', async ({ page }) => {
    await loginFarmer(page);
    await page.goto('/farmer/dashboard');
    await expect(page.locator('body')).toBeVisible();
});

test('TC-CMP-002', async ({ page }) => {
    await loginFarmer(page);
    await page.setViewportSize({ width: 360, height: 800 });
    await page.waitForTimeout(200);
    expect(await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2)).toBeFalsy();
});

test('TC-CMP-003', async ({ page }) => {
    await loginFarmer(page);
    await page.setViewportSize({ width: 768, height: 1024 });
    await page.waitForTimeout(200);
    expect(await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2)).toBeFalsy();
});

test('TC-CMP-004', async ({ page }) => {
    await loginFarmer(page);
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.waitForTimeout(200);
    expect(await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2)).toBeFalsy();
});

test('TC-CMP-005', async ({ page }) => {
    await loginFarmer(page);
    const text = await page.locator('body').innerText();
    expect(text.length).toBeGreaterThan(100);
});

test('TC-LOC-001', async ({ page }) => {
    await loginFarmer(page);
    await page.setViewportSize({ width: 1280, height: 800 });
    const filBtn = page.locator('button[value="fil"], form[action*="language"] button:has-text("FIL"), [data-lang="fil"]').first();
    if (await filBtn.count() > 0) {
        await filBtn.click();
        await page.waitForTimeout(500);
    }
    for (const url of ['/farmer/dashboard', '/farmer/my-farm', '/analysis/yield', '/planting-advisories']) {
        await page.goto(url);
        const text = await page.locator('body').innerText();
        expect(text).not.toMatch(/\b(farmer|redesign|yield_request)\.[a-z_]+\b/);
    }
});

test('TC-LOC-002', async ({ page }) => {
    await loginFarmer(page);
    await page.setViewportSize({ width: 1280, height: 800 });
    const enBtn = page.locator('button[value="en"], form[action*="language"] button:has-text("EN"), [data-lang="en"]').first();
    if (await enBtn.count() > 0) {
        await enBtn.click();
        await page.waitForTimeout(500);
    }
    await page.goto('/farmer/dashboard');
    const text = await page.locator('body').innerText();
    expect(text).not.toMatch(/\b(farmer|redesign|yield_request)\.[a-z_]+\b/);
});
