// Starts the site for the Playwright browser tests on its own throwaway SQLite database, so they never touch the
// shared database in .env. Cross-platform replacement for serve.sh (Playwright runs its webServer command through
// cmd.exe on Windows, which cannot run `VAR=… bash …`). Each run owns a unique port, database, session folder and logs.
//
// The server must answer several requests at once: a page asks for its CSS, JS and images in parallel.
//   Linux/macOS  php -S with PHP_CLI_SERVER_WORKERS=4
//   Windows      XAMPP's Apache + four php-cgi workers (deploy/apache/httpd-iclimate.conf): PHP's built-in server
//                serves one connection at a time there and Windows resets the browser's other connections, which
//                failed most specs with net::ERR_CONNECTION_RESET. Set PLAYWRIGHT_WEB_SERVER=php to force php -S.
//
// Environment: PLAYWRIGHT_PORT (required), PLAYWRIGHT_PHP (php binary, default "php" on PATH),
// PLAYWRIGHT_APACHE (default C:\xampp\apache), PLAYWRIGHT_FCGI_BASE (default port + 1000), PLAYWRIGHT_ML_URL,
// BROWSER_CACHE_STORE (default array), PLAYWRIGHT_REVERB=1 (live updates on: also starts Reverb on .env's
// REVERB_SERVER_PORT, the port the built bundle connects to, so realtime-live.spec.mjs can watch a page update itself).
import { spawn, spawnSync, execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const port = Number(process.env.PLAYWRIGHT_PORT);
if (!port) {
    console.error('PLAYWRIGHT_PORT must be supplied by playwright.config.mjs');
    process.exit(1);
}
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const isWindows = process.platform === 'win32';
const runDir = path.join(process.env.TMPDIR || os.tmpdir(), `iclimate-browser-${port}-${process.pid}`);
const dbFile = path.join(runDir, 'database.sqlite');
const appUrl = `http://127.0.0.1:${port}`;
fs.mkdirSync(path.join(runDir, 'sessions'), { recursive: true });
fs.writeFileSync(dbFile, '');

const testEnv = {
    APP_ENV: 'local',
    APP_DEBUG: 'true',
    APP_URL: appUrl,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: dbFile,
    DB_URL: '',
    CACHE_STORE: process.env.BROWSER_CACHE_STORE || 'array',
    SESSION_DRIVER: 'file',
    SESSION_FILES: path.join(runDir, 'sessions'),
    SESSION_COOKIE: `iclimate-browser-${port}-session`,
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'log',
    BROADCAST_CONNECTION: process.env.PLAYWRIGHT_REVERB === '1' ? 'reverb' : 'null',
    ICLIMATE_EXCLUDE_SAMPLE_DATA: 'true',
    // Dashboards opened by the login tests call outside services; keep those calls short (or off). The ML service gets
    // an unroutable port, as in phpunit.xml.
    FARMING_AI_API_URL: process.env.PLAYWRIGHT_ML_URL || 'http://127.0.0.1:19999',
    OPEN_METEO_TIMEOUT: '4',
    WEATHERAPI_TIMEOUT: '4',
    WEATHER_API_TIMEOUT: '4',
    PAGASA_ADVISORIES_ENABLED: 'false',
    GROQ_ENABLED: 'false',
};
const env = { ...process.env, ...testEnv };

const php = process.env.PLAYWRIGHT_PHP || 'php';
const children = [];
let stopping = false;

function stop(code = 0) {
    if (stopping) return;
    stopping = true;
    for (const child of children) {
        if (child.exitCode !== null) continue;
        try {
            // Apache starts its own child process: end the whole tree.
            if (isWindows) execFileSync('taskkill', ['/PID', String(child.pid), '/T', '/F'], { stdio: 'ignore' });
            else child.kill('SIGTERM');
        } catch { /* already gone */ }
    }
    setTimeout(() => {
        // A failed start keeps its logs for reading; a normal stop removes the throwaway database and logs.
        if (code === 0) {
            try { fs.rmSync(runDir, { recursive: true, force: true }); } catch { /* a log may still be open on Windows */ }
        }
        process.exit(code);
    }, 500);
}
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP', 'SIGBREAK']) process.on(signal, () => stop(0));

function artisan(args) {
    const result = spawnSync(php, args, { cwd: root, env, stdio: ['ignore', 'ignore', 'inherit'] });
    if (result.status !== 0) {
        console.error(`"${php} ${args.join(' ')}" failed (exit ${result.status ?? result.error?.message}).`);
        stop(1);
        throw new Error('setup failed');
    }
}

function start(command, args, logName, options = {}) {
    const log = fs.openSync(path.join(runDir, logName), 'a');
    const child = spawn(command, args, { cwd: options.cwd || root, env: options.env || env, stdio: ['ignore', log, log], windowsHide: true });
    child.on('exit', (code) => {
        if (!stopping) {
            console.error(`${path.basename(command)} stopped (exit ${code}); see ${path.join(runDir, logName)}`);
            stop(1);
        }
    });
    children.push(child);
    return child;
}

/** The php binary's full path (php-cgi.exe sits next to it on Windows). */
function phpPath() {
    if (path.isAbsolute(php)) return php;
    const found = spawnSync(isWindows ? 'where' : 'which', [php], { encoding: 'utf8' });
    return (found.stdout || '').split(/\r?\n/).find(Boolean) || php;
}

artisan(['artisan', 'config:clear']);
artisan(['artisan', 'migrate:fresh', '--force']);
artisan(['tests/Browser/seed-landing.php']);
// Compile every Blade view once, before several PHP workers start: on Windows two workers compiling the same view at
// the same moment collide on the rename into storage/framework/views ("Access is denied"), which failed the first page.
artisan(['tests/Browser/compile-views.php']);

if (process.env.PLAYWRIGHT_REVERB === '1') {
    // Reverb's own host/port and app keys come from .env (the same ones the built bundle uses).
    start(php, ['artisan', 'reverb:start'], 'reverb.log');
}

const apacheDir = process.env.PLAYWRIGHT_APACHE || 'C:\\xampp\\apache';
const phpCgi = path.join(path.dirname(phpPath()), 'php-cgi.exe');
const useApache = isWindows && process.env.PLAYWRIGHT_WEB_SERVER !== 'php'
    && fs.existsSync(path.join(apacheDir, 'bin', 'httpd.exe')) && fs.existsSync(phpCgi);

if (useApache) {
    const fcgiBase = Number(process.env.PLAYWRIGHT_FCGI_BASE || port + 1000);
    const fcgiPorts = [0, 1, 2, 3].map((i) => fcgiBase + i);
    for (const fcgi of fcgiPorts) {
        // php-cgi ends itself after 500 requests by default; 0 keeps it serving for the whole run.
        start(phpCgi, ['-d', 'expose_php=0', '-d', 'display_errors=0', '-d', 'display_startup_errors=0', '-d', 'upload_max_filesize=55M', '-d', 'post_max_size=55M', '-d', 'memory_limit=256M', '-b', `127.0.0.1:${fcgi}`], `php-cgi-${fcgi}.log`,
            { cwd: path.join(root, 'public'), env: { ...env, PHP_FCGI_MAX_REQUESTS: '0' } });
    }
    const fwd = (p) => p.replace(/\\/g, '/');
    const defines = [`ICLIMATE_ROOT ${fwd(root)}`, `ICLIMATE_APACHE ${fwd(apacheDir)}`, `ICLIMATE_PORT ${port}`,
        'ICLIMATE_BIND 127.0.0.1', `ICLIMATE_LOGS ${fwd(runDir)}`, ...fcgiPorts.map((p, i) => `ICLIMATE_FCGI_${i + 1} ${p}`)];
    // Every test setting also goes to PHP as a FastCGI parameter ($_SERVER, read first by Laravel), so no request can
    // fall back to .env's real database. In a file, not on the command line: Apache on Windows restarts itself with the
    // same arguments for its worker process, and quoted values do not survive that. -c runs after the config file,
    // which loads mod_env.
    const envConf = path.join(runDir, 'test-env.conf');
    fs.writeFileSync(envConf, Object.entries(testEnv).map(([key, value]) => `SetEnv ${key} "${fwd(String(value))}"`).join('\n') + '\n');
    start(path.join(apacheDir, 'bin', 'httpd.exe'), [...defines.flatMap((d) => ['-C', `Define ${d}`]), '-f', `${fwd(root)}/deploy/apache/httpd-iclimate.conf`, '-c', `Include ${fwd(envConf)}`], 'apache-console.log');
} else {
    // Laravel's router script resolves index.php from the working directory, as `artisan serve` does.
    start(php, ['-S', `127.0.0.1:${port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], 'server.log',
        { cwd: path.join(root, 'public'), env: { ...env, PHP_CLI_SERVER_WORKERS: process.env.PHP_CLI_SERVER_WORKERS || '4' } });
}

// Ready once /login answers; then this process stays up until Playwright stops it.
const deadline = Date.now() + 60_000;
for (;;) {
    try {
        const res = await fetch(`${appUrl}/login`, { redirect: 'manual' });
        if (res.status < 500) break;
    } catch { /* not listening yet */ }
    if (Date.now() > deadline) {
        console.error(`Timed out waiting for ${appUrl}; logs in ${runDir}`);
        stop(1);
        break;
    }
    await new Promise((resolve) => setTimeout(resolve, 500));
}
// Safety check: sign in as an account that exists only in the throwaway database (tests/Browser/seed-landing.php).
// If the server were reading .env's real database instead, this fails and nothing else runs.
async function usesTestDatabase() {
    const jar = new Map();
    const keep = (res) => (res.headers.getSetCookie?.() || []).forEach((c) => { const [pair] = c.split(';'); const i = pair.indexOf('='); jar.set(pair.slice(0, i), pair.slice(i + 1)); });
    const cookie = () => [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
    const page = await fetch(`${appUrl}/`, { redirect: 'manual' });
    keep(page);
    const token = (await page.text()).match(/name="_token" value="([^"]+)"/)?.[1];
    if (!token) return false;
    const res = await fetch(`${appUrl}/login`, {
        method: 'POST', redirect: 'manual',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', Cookie: cookie(), Referer: `${appUrl}/` },
        body: new URLSearchParams({ _token: token, email: 'mao@browser.test', password: 'password' }),
    });
    return res.status === 302 && /\/mao\/dashboard/.test(res.headers.get('location') || '');
}
if (!stopping && !(await usesTestDatabase())) {
    console.error(`The server on ${appUrl} did not accept the throwaway test account, so it may be reading the real database. Stopped.`);
    stop(1);
} else if (!stopping) {
    console.log(`Browser-test server ready on ${appUrl} (${useApache ? 'Apache + php-cgi' : 'php -S'}), database ${dbFile}`);
    setInterval(() => {}, 1 << 30);
}
