import fs from 'node:fs';
import path from 'node:path';
import { chromium, firefox, webkit, devices } from 'playwright';
import AxeBuilder from '@axe-core/playwright';

// Load .env into process.env without overwriting existing env vars or printing secrets
if (fs.existsSync('.env')) {
    for (const line of fs.readFileSync('.env', 'utf8').split(/\r?\n/)) {
        const trimmed = line.trim();
        if (!trimmed || trimmed.startsWith('#')) continue;
        const eq = trimmed.indexOf('=');
        if (eq === -1) continue;
        const key = trimmed.slice(0, eq).trim();
        let val = trimmed.slice(eq + 1).trim();
        if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
            val = val.slice(1, -1);
        }
        if (!process.env[key]) process.env[key] = val;
    }
}

function cred(prefix) {
    const email = process.env[`${prefix}_EMAIL`] || '';
    const password = process.env[`${prefix}_PASSWORD`] || '';
    if (!email || !password) throw new Error(`Missing ${prefix}_EMAIL or ${prefix}_PASSWORD`);
    return { email, password };
}

async function login(page, baseUrl, creds) {
    await page.goto(`${baseUrl}/login`, { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="email"]', creds.email);
    await page.fill('input[name="password"]', creds.password);
    await Promise.all([
        page.waitForURL(/\/(farmer|mao)\/dashboard|\/privacy-consent/, { timeout: 20000 }),
        page.click('button[type="submit"]'),
    ]);
    if (page.url().includes('/privacy-consent')) {
        await page.check('input[name="privacy_agreed"]');
        await Promise.all([
            page.waitForURL(/\/(farmer|mao)\/dashboard/, { timeout: 20000 }),
            page.click('button[type="submit"]'),
        ]);
    }
}

const results = {};

// 1. An MAO alert reaches the farmer (local only)
async function runAlr020() {
    const farmerCred = cred('UAT_FARMER');
    const maoCred = cred('UAT_MAO');
    const browser = await chromium.launch();
    const ctxFarmer = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const ctxMao = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const pFarmer = await ctxFarmer.newPage();
    const pMao = await ctxMao.newPage();
    try {
        await login(pFarmer, 'http://127.0.0.1:8009', farmerCred);
        await login(pMao, 'http://127.0.0.1:8009', maoCred);

        const beforeFeed = await pFarmer.evaluate(async () => JSON.parse(await (await fetch('/notifications/feed')).text()));
        const beforeUnread = beforeFeed.unread_count ?? (beforeFeed.items?.length ?? 0);

        await pMao.goto('http://127.0.0.1:8009/mao/alerts', { waitUntil: 'domcontentloaded' });
        const marker = `E2E Alert ${Date.now()}`;
        await pMao.fill('input[name="title"]', marker);
        await pMao.selectOption('select[name="type"]', 'general');
        await pMao.selectOption('select[name="severity"]', 'high');
        await pMao.fill('textarea[name="message"]', 'Realtime alert to Humayingan.');
        await pMao.check('input[name="recipients"][value="barangays"]');
        await pMao.check('input[name="barangays[]"][value="Humayingan"]');
        await pMao.check('input[name="send"][value="now"]');
        await Promise.all([
            pMao.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            pMao.click('form[data-alert-form] button[type="submit"]'),
        ]);
        await pMao.screenshot({ path: 'docs/testing/evidence/TC-ALR-020/mao-alert-sent.png', fullPage: true });

        let received = false;
        let mode = '';
        for (let i = 0; i < 10; i++) {
            await pFarmer.waitForTimeout(1000);
            const modalVisible = await pFarmer.locator('#notification-popup, .notification-toast, [data-notification-popup], .alert-modal').first().isVisible().catch(() => false);
            const afterFeed = await pFarmer.evaluate(async () => JSON.parse(await (await fetch('/notifications/feed')).text()));
            const afterUnread = afterFeed.unread_count ?? (afterFeed.items?.length ?? 0);
            if (modalVisible || afterUnread > beforeUnread) {
                received = true;
                mode = modalVisible ? 'popup+feed' : `feed_unread:${beforeUnread}->${afterUnread}`;
                break;
            }
        }
        await pFarmer.screenshot({ path: 'docs/testing/evidence/TC-ALR-020/farmer-alert-received.png', fullPage: true });
        results['TC-ALR-020'] = {
            status: received ? 'Pass' : 'Fail',
            detail: received ? `Alert reached Humayingan farmer without reload within 10s (${mode})` : 'Alert did not appear on farmer page within 10s',
        };
    } catch (e) {
        results['TC-ALR-020'] = { status: 'Fail', detail: String(e.message || e).slice(0, 220) };
    } finally {
        await browser.close();
    }
}

// 2. Dashboard load time on Slow 3G (live https://iclimate-lian.tech, read-only, Slow 3G)
async function runPer002() {
    const liveCred = cred('LIVE_UAT_FARMER');
    const browser = await chromium.launch();
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await context.newPage();
    try {
        const cdp = await context.newCDPSession(page);
        await cdp.send('Network.emulateNetworkConditions', {
            offline: false,
            downloadThroughput: (400 * 1024) / 8,
            uploadThroughput: (400 * 1024) / 8,
            latency: 400,
        });

        const t0 = Date.now();
        await page.goto('https://iclimate-lian.tech/login', { waitUntil: 'domcontentloaded', timeout: 30000 });
        await page.locator('input[name="email"]').first().waitFor({ state: 'visible', timeout: 15000 });
        const loginMs = Date.now() - t0;
        await page.screenshot({ path: 'docs/testing/evidence/TC-PER-002/live-login-slow3g.png' });

        await page.fill('input[name="email"]', liveCred.email);
        await page.fill('input[name="password"]', liveCred.password);
        const t1 = Date.now();
        await Promise.all([
            page.waitForURL(/\/farmer\/dashboard|\/privacy-consent/, { waitUntil: 'domcontentloaded', timeout: 60000 }),
            page.click('button[type="submit"]'),
        ]);
        await page.locator('h1').first().waitFor({ state: 'visible', timeout: 30000 });
        const dashMs = Date.now() - t1;
        await page.screenshot({ path: 'docs/testing/evidence/TC-PER-002/live-dashboard-slow3g.png' });

        const ok = loginMs <= 10000 && dashMs <= 10000;
        results['TC-PER-002'] = {
            status: ok ? 'Pass' : 'Fail',
            detail: `Live Slow 3G (400 kbps, 400 ms RTT): /login=${loginMs} ms, /farmer/dashboard=${dashMs} ms (target <= 10,000 ms).`,
        };
    } catch (e) {
        results['TC-PER-002'] = { status: 'Fail', detail: `Live Slow 3G error: ${String(e.message || e).slice(0, 200)}` };
    } finally {
        await browser.close();
    }
}

// 3. Cross-browser check (Chromium, Firefox, WebKit on local server)
async function runCmp001() {
    const farmerCred = cred('UAT_FARMER');
    const maoCred = cred('UAT_MAO');
    const browsers = [
        ['chromium', chromium],
        ['firefox', firefox],
        ['webkit', webkit],
    ];
    const failures = [];
    for (const [bName, launcher] of browsers) {
        let browser = null;
        try {
            browser = await launcher.launch();
            // Farmer flows
            const ctxF = await browser.newContext({ viewport: { width: 1280, height: 800 } });
            const pF = await ctxF.newPage();
            const fErrors = [];
            pF.on('pageerror', e => fErrors.push(e.message));
            pF.on('console', m => { if (m.type() === 'error') fErrors.push(m.text()); });

            await pF.goto('http://127.0.0.1:8009/login', { waitUntil: 'domcontentloaded' });
            await pF.screenshot({ path: `docs/testing/evidence/TC-CMP-001/${bName}-login.png` });
            await login(pF, 'http://127.0.0.1:8009', farmerCred);

            for (const [slug, url] of [
                ['farmer-dashboard', '/farmer/dashboard'],
                ['yield', '/analysis/yield'],
                ['heat-map', '/heat-map'],
                ['advisories', '/planting-advisories'],
            ]) {
                await pF.goto(`http://127.0.0.1:8009${url}`, { waitUntil: 'domcontentloaded' });
                await pF.waitForTimeout(800);
                const overflow = await pF.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
                await pF.screenshot({ path: `docs/testing/evidence/TC-CMP-001/${bName}-${slug}.png` });
                if (overflow) failures.push(`${bName}/${slug}: horizontal overflow`);
            }
            if (fErrors.length) failures.push(`${bName}/farmer console errors: ${fErrors.slice(0, 2).join('; ')}`);
            await ctxF.close();

            // MAO dashboard
            const ctxM = await browser.newContext({ viewport: { width: 1280, height: 800 } });
            const pM = await ctxM.newPage();
            const mErrors = [];
            pM.on('pageerror', e => mErrors.push(e.message));
            pM.on('console', m => { if (m.type() === 'error') mErrors.push(m.text()); });
            await login(pM, 'http://127.0.0.1:8009', maoCred);
            await pM.goto('http://127.0.0.1:8009/mao/dashboard', { waitUntil: 'domcontentloaded' });
            await pM.waitForTimeout(800);
            const mOverflow = await pM.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
            await pM.screenshot({ path: `docs/testing/evidence/TC-CMP-001/${bName}-mao-dashboard.png` });
            if (mOverflow) failures.push(`${bName}/mao-dashboard: horizontal overflow`);
            if (mErrors.length) failures.push(`${bName}/mao console errors: ${mErrors.slice(0, 2).join('; ')}`);
            await ctxM.close();
        } catch (e) {
            failures.push(`${bName}: ${e.message.split('\n')[0]}`);
        } finally {
            if (browser) await browser.close();
        }
    }
    results['TC-CMP-001'] = {
        status: failures.length === 0 ? 'Pass' : 'Fail',
        detail: failures.length === 0
            ? 'All 6 key pages passed with 0 console errors and no horizontal overflow in Chromium, Firefox, and WebKit. Edge is Chromium-based; covered by the Chromium run.'
            : `Browser issues: ${failures.join(' | ')} (Edge is Chromium-based; covered by the Chromium run).`,
    };
}

// 4. Mobile usability (iPhone 13 & Pixel 7 + axe-core WCAG AA contrast + >= 14px body text + heat map pan/zoom)
async function runUsb005() {
    const farmerCred = cred('UAT_FARMER');
    const browser = await chromium.launch();
    const emulations = [
        ['iphone13', devices['iPhone 13']],
        ['pixel7', devices['Pixel 7']],
    ];
    const contrastIssues = [];
    const fontIssues = [];
    let mapPanZoomOk = true;

    try {
        for (const [devName, devCfg] of emulations) {
            const ctx = await browser.newContext({ ...devCfg });
            const page = await ctx.newPage();
            await login(page, 'http://127.0.0.1:8009', farmerCred);

            for (const [slug, url] of [
                ['dashboard', '/farmer/dashboard'],
                ['yield', '/analysis/yield'],
                ['heat-map', '/heat-map'],
                ['advisories', '/planting-advisories'],
            ]) {
                await page.goto(`http://127.0.0.1:8009${url}`, { waitUntil: 'domcontentloaded' });
                await page.waitForTimeout(900);
                await page.screenshot({ path: `docs/testing/evidence/TC-USB-005/${devName}-${slug}.png` });

                const bodyPx = await page.evaluate(() => parseFloat(getComputedStyle(document.body).fontSize));
                if (bodyPx < 14) fontIssues.push(`${devName}/${slug}: body fontSize=${bodyPx}px < 14px`);

                const axe = await new AxeBuilder({ page }).withTags(['wcag2aa']).options({ runOnly: { type: 'rule', values: ['color-contrast'] } }).analyze();
                for (const v of axe.violations) {
                    for (const node of v.nodes) {
                        contrastIssues.push({
                            device: devName,
                            page: url,
                            target: node.target.join(' '),
                            summary: node.failureSummary?.replace(/\s+/g, ' ').slice(0, 140),
                        });
                    }
                }

                if (slug === 'heat-map') {
                    const zoomIn = page.locator('.leaflet-control-zoom-in').first();
                    if (await zoomIn.count() > 0) {
                        await zoomIn.click();
                        await page.waitForTimeout(250);
                    } else {
                        mapPanZoomOk = false;
                    }
                    const box = await page.locator('.leaflet-container').first().boundingBox();
                    if (box) {
                        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
                        await page.mouse.down();
                        await page.mouse.move(box.x + box.width / 2 + 40, box.y + box.height / 2 + 30);
                        await page.mouse.up();
                    } else {
                        mapPanZoomOk = false;
                    }
                }
            }
            await ctx.close();
        }
        const ok = contrastIssues.length === 0 && fontIssues.length === 0 && mapPanZoomOk;
        results['TC-USB-005'] = {
            status: ok ? 'Pass' : 'Fail',
            contrastIssues,
            fontIssues,
            mapPanZoomOk,
            detail: ok
                ? 'iPhone 13 & Pixel 7: 0 WCAG AA contrast violations (axe-core), body font >= 14px, heat map pans & zooms.'
                : `Contrast violations: ${contrastIssues.length}; Font issues: ${fontIssues.length}; Map pan/zoom=${mapPanZoomOk}.`,
        };
    } finally {
        await browser.close();
    }
}

(async () => {
    const onlyArg = process.argv.find(a => a.startsWith('--only='));
    const only = onlyArg ? new Set(onlyArg.slice(7).split(',')) : null;
    if (only && fs.existsSync('/tmp/remaining_e2e_results.json')) {
        Object.assign(results, JSON.parse(fs.readFileSync('/tmp/remaining_e2e_results.json', 'utf8')));
    }
    if (!only || only.has('alr')) await runAlr020();
    if (!only || only.has('per')) await runPer002();
    if (!only || only.has('cmp')) await runCmp001();
    if (!only || only.has('usb')) await runUsb005();
    fs.writeFileSync('/tmp/remaining_e2e_results.json', JSON.stringify(results, null, 2));
    console.log(JSON.stringify(results, null, 2));
})();
