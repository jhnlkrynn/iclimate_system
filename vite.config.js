import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { readdirSync, readFileSync, writeFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { brotliCompressSync, gzipSync, constants as zlib } from 'node:zlib';

// TC-PER-002 (2026-12-07): every built text file is also stored compressed at the highest levels (Brotli 11, about 17%
// smaller than the gzip the server made on the fly; gzip 9 for older browsers). Apache and Nginx send these files as they
// are (deploy/apache/httpd-iclimate.conf, deploy/nginx/iclimate.conf), so nothing is compressed per request.
const precompress = () => ({
    name: 'iclimate-precompress',
    apply: 'build',
    closeBundle() {
        const dir = join(process.cwd(), 'public', 'build', 'assets');
        for (const name of readdirSync(dir)) {
            if (!/\.(css|js|svg|json)$/.test(name)) continue;
            const file = join(dir, name);
            const data = readFileSync(file);
            if (statSync(file).size < 1024) continue;
            writeFileSync(`${file}.br`, brotliCompressSync(data, { params: { [zlib.BROTLI_PARAM_QUALITY]: 11, [zlib.BROTLI_PARAM_SIZE_HINT]: data.length } }));
            writeFileSync(`${file}.gz`, gzipSync(data, { level: 9 }));
        }
    },
});

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/guest.css', 'resources/css/leaflet.css', 'resources/css/ui-refresh.css', 'resources/css/glass-system.css', 'resources/css/sidebar.css', 'resources/css/theme.css', 'resources/css/app-shell.css', 'resources/css/app-magic.css', 'resources/css/shell-bundle.css', 'resources/css/gov-theme.css', 'resources/css/accessibility.css', 'resources/css/pages/weather-predictions.css', 'resources/css/pages/heat-map.css', 'resources/css/pages/community-feed.css', 'resources/css/landing.css', 'resources/css/pages/account-light.css', 'resources/css/redesign.css', 'resources/css/late-bundle.css', 'resources/css/late-bundle-accounts.css', 'resources/js/app.js', 'resources/js/landing.js'],
            refresh: true,
        }),
        precompress(),
    ],
});
