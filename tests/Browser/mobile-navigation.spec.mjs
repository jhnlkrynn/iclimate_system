import { test, expect } from '@playwright/test';

const accounts = [
    ['farmer', 'farmer@browser.test', '/farmer/dashboard', [/Today|Ngayon/, 'Heat Map', /Advisories|Advice/, /My Farm|Aking Farm/, 'More']],
    ['mao', 'mao@browser.test', '/mao/dashboard', ['Home', 'Heat Map', /Forecast|Panahon/, /Advisories|Advice/, 'More']],
];
const RESPONSIVE_VIEWPORTS = [
    [320, 568],
    [375, 667],
    [390, 844],
    [430, 932],
    [768, 1024],
    [1366, 768],
    [1920, 1080],
];

async function logIn(page, email, dashboard) {
    await page.goto('/#login');
    await page.locator('#login-email').fill(email);
    await page.locator('#login-password').fill('password');
    await page.locator('[data-login-form] button[type="submit"]').click();
    await page.waitForURL(`**${dashboard}`, { waitUntil: 'commit' });
    await page.waitForLoadState('domcontentloaded');
    await page.evaluate(() => {
        const m = document.getElementById('icWeatherAlertModal');
        if (m) {
            try { localStorage.setItem('iclimate.weather_alert_dismissed', m.getAttribute('data-alert-key') || ''); } catch (e) {}
            m.classList.remove('is-open');
            m.hidden = true;
        }
        document.documentElement.classList.remove('ic-alert-modal-lock');
    });
}

for (const [role, email, dashboard, labels] of accounts) {
    test(`${role} mobile navigation mirrors the role drawer`, async ({ page }, testInfo) => {
        test.skip(testInfo.project.name !== 'mobile-375', 'Mobile navigation is intentionally hidden on desktop.');
        await logIn(page, email, dashboard);

        const nav = page.locator('[data-mobile-nav]');
        await expect(nav).toBeVisible();
        await expect(nav.locator('.mobile-tab')).toHaveCount(5);
        for (const label of labels) await expect(nav).toContainText(label);
        await expect(page.locator('#mobileSidebar')).toBeAttached();
        await expect(page.locator('body')).not.toHaveCSS('overflow', 'hidden');

        await nav.locator('[data-mobile-more-open]').click();
        const sheet = page.locator('[data-mobile-more]');
        await expect(sheet).toBeVisible();
        await expect(page.locator('body')).toHaveClass(/mobile-nav-open/);
        await page.keyboard.press('Escape');
        await expect(sheet).toBeHidden();
        await expect(page.locator('body')).not.toHaveClass(/mobile-nav-open/);

        if (role === 'farmer') {
            await nav.locator('[data-mobile-more-open]').click();
            await expect(sheet).toBeVisible();
            await expect(sheet).not.toContainText('MAO Staff');
            await expect(sheet).toContainText(/Daily farm tools|Araw-araw na gamit/i);
            await expect(sheet).toContainText(/Today's weather and your farm|Panahon ngayon at iyong bukid/);
            await expect(sheet).toContainText(/Talk to the MAO|Makipag-usap sa MAO/);
            await expect(sheet.locator('.mobile-more-row.is-active')).toHaveCount(1);
            await page.screenshot({ path: testInfo.outputPath('farmer-more-sheet-375.png'), fullPage: false });
            await page.screenshot({ path: '/Users/johnlukereynon/.gemini/antigravity/brain/9e1eb14f-3b21-42e9-8d83-1159b07d2ea2/farmer-more-sheet-375.png', fullPage: false });
            await sheet.locator('button[data-mobile-more-close]').click();
            await expect(sheet).toBeHidden();
        }
        await expect(nav.locator('[data-mobile-season-line]')).toBeVisible();

        for (const [width, height] of RESPONSIVE_VIEWPORTS) {
            await page.setViewportSize({ width, height });
            const layout = await page.evaluate(() => {
                const root = document.documentElement;
                const main = document.querySelector('.app-main');
                const pageContent = document.querySelector('.page-shell');
                const navBar = document.querySelector('[data-mobile-nav]');

                return {
                    viewportWidth: root.clientWidth,
                    pageWidth: root.scrollWidth,
                    contentWidth: main.clientWidth,
                    contentScrollWidth: main.scrollWidth,
                    navVisible: getComputedStyle(navBar).display !== 'none',
                    navBottom: navBar.getBoundingClientRect().bottom,
                    navHeight: navBar.getBoundingClientRect().height,
                    pageBottomPadding: parseFloat(getComputedStyle(pageContent).paddingBottom),
                    viewportFit: document.querySelector('meta[name="viewport"]').content.includes('viewport-fit=cover'),
                    viewportHeight: innerHeight,
                };
            });

            expect(layout.pageWidth, `${role} page overflows at ${width}px`).toBeLessThanOrEqual(layout.viewportWidth);
            expect(layout.contentScrollWidth, `${role} content overflows at ${width}px`).toBeLessThanOrEqual(layout.contentWidth);
            expect(layout.navVisible, `mobile navigation visibility at ${width}px`).toBe(width < 768);
            if (width < 768) {
                expect(layout.navBottom).toBeGreaterThanOrEqual(layout.viewportHeight - 1);
                expect(layout.pageBottomPadding).toBeGreaterThanOrEqual(layout.navHeight - 1);
                expect(layout.viewportFit).toBe(true);
            }
        }

        await page.setViewportSize({ width: 375, height: 740 });
        await page.screenshot({ path: testInfo.outputPath(`${role}-375.png`), fullPage: false });
        await page.setViewportSize({ width: 414, height: 740 });
        await page.screenshot({ path: testInfo.outputPath(`${role}-414.png`), fullPage: false });
    });
}
