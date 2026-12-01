import { defineConfig } from '@playwright/test';
const port = Number(process.env.PLAYWRIGHT_PORT || 8123);
const baseURL = 'http://127.0.0.1:' + port;

// Browser tests for the public landing page. `npm run test:browser` starts the site on a throwaway SQLite
// database (tests/Browser/serve.mjs: Apache + php-cgi on Windows, php -S with workers elsewhere); run `npm run build`
// first so the page has its assets. A server already listening on the port is reused, so you can start one yourself
// (`PLAYWRIGHT_PORT=8123 node tests/Browser/serve.mjs`); in CI a fresh one is always started. The specs add records,
// so restart the server for a clean run.
// On macOS run it as `caffeinate -dimsu npm run test:browser` when the machine may idle: an idle Mac freezes the
// headless browser for minutes at a time, which shows up as random scroll and timeout failures.
export default defineConfig({
    testDir: 'tests/Browser',
    outputDir: `test-results/port-${port}`,
    fullyParallel: false,
    workers: 1,
    timeout: 30_000,
    reporter: 'list',
    use: {
        baseURL,
        trace: 'retain-on-failure',
        // The scroll animations are switched off for the suite so timing never makes a test flaky; the reveal tests in
        // tests/Browser/landing.spec.mjs turn them back on where they check the motion itself.
        reducedMotion: 'reduce',
    },
    projects: [
        { name: 'desktop-1280', use: { browserName: 'chromium', viewport: { width: 1280, height: 800 } } },
        { name: 'mobile-375', use: { browserName: 'chromium', viewport: { width: 375, height: 740 }, isMobile: true, hasTouch: true } },
    ],
    webServer: {
        // No shell syntax: Playwright runs this through cmd.exe on Windows and sh elsewhere.
        command: 'node tests/Browser/serve.mjs',
        env: { PLAYWRIGHT_PORT: String(port) },
        url: baseURL + '/login',
        timeout: 180_000,
        reuseExistingServer: !process.env.CI,
        stdout: 'pipe',
    },
});
