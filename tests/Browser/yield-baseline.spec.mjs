import { test, expect } from '@playwright/test';
// Adviser-approved 2026-12-06: while no yield model passes the accuracy gate, a finished estimate is the labelled baseline
// (average of past same seasons, with range and sources), never an unlabelled model number.

async function signInFarmer(page) {
    await page.goto('/login');
    await page.locator('#login-email').fill('yield@browser.test');
    await page.locator('#login-password').fill('password');
    await page.locator('[data-login-form] button[type="submit"]').click();
    await expect(page).toHaveURL(/\/farmer\/dashboard$/);
}

test('a finished estimate shows the labelled baseline with its range and sources', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop-1280', 'one viewport is enough');
    await signInFarmer(page);
    await page.goto('/analysis/yield');
    await page.locator('select[name="season"]').selectOption('Wet');
    await page.locator('form[action$="/analysis/yield"] button[type="submit"]').click();
    await expect(page).toHaveURL(/\/analysis\/yield/);

    const card = page.locator('[data-yield-latest]');
    await expect(card.locator('[data-baseline-label]')).toContainText('Based on the average of past 5 wet seasons, not a model prediction.');
    await expect(card.locator('[data-baseline-range]')).toContainText('Range in those seasons:');
    await expect(card).toContainText('Method: baseline (average of past seasons, no model)');
    await expect(card).toContainText('PSA OpenSTAT');
});

test('a baseline that finishes while the page is open appears without a reload', async ({ page }, info) => {
    test.skip(process.env.PLAYWRIGHT_REVERB !== '1', 'live status needs PLAYWRIGHT_REVERB=1 (Reverb running)');
    test.skip(info.project.name !== 'desktop-1280', 'one viewport is enough');
    await signInFarmer(page);
    await page.goto('/analysis/yield');
    await page.locator('select[name="season"]').selectOption('Wet');
    await page.locator('form[action$="/analysis/yield"] button[type="submit"]').click();
    await page.waitForFunction(() => typeof window.iClimatePredictionApply === 'function', null, { timeout: 15000 });

    // Put the card back to "running", as the page looked before the job finished; then the finished status arrives.
    await page.evaluate(() => {
        window.__noReload = true;
        const card = document.querySelector('[data-yield-latest]');
        card.dataset.predictionStatus = 'processing';
        card.innerHTML = '<p data-still-running>Preparing…</p>';
        window.iClimatePredictionApply(card, { status: 'completed', method: 'baseline' });
    });

    const card = page.locator('[data-yield-latest]');
    await expect(card.locator('[data-baseline-label]')).toContainText('not a model prediction', { timeout: 10000 });
    await expect(page.locator('[data-still-running]')).toHaveCount(0);
    expect(await page.evaluate(() => window.__noReload === true)).toBe(true);
});
