import { test, expect } from '@playwright/test';
import { requireAccount } from './uat-credentials.mjs';

async function loginAsFarmer(page) {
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

test('TC-FDB-010', async ({ page }) => {
    await loginAsFarmer(page);
    await expect(page).toHaveURL(/\/farmer\/dashboard/);
    const kpiBtn = page.locator('[data-kpi-card], [data-bs-toggle="modal"]').first();
    if (await kpiBtn.count() > 0) {
        await kpiBtn.click();
        await page.waitForTimeout(300);
        await page.keyboard.press('Escape');
    }
    await expect(page.locator('h1')).toBeVisible();
});

test('TC-FDB-029', async ({ page }) => {
    await loginAsFarmer(page);
    await page.setViewportSize({ width: 360, height: 740 });
    await page.waitForTimeout(200);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
    expect(overflow).toBeFalsy();
});
