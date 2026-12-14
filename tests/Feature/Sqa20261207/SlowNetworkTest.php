<?php

namespace Tests\Feature\Sqa20261207;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TC-PER-002 (2026-12-07): on Slow 3G the farmer and MAO dashboards' main content must show within 10 s. Measured on
 * the iclimate_test copy (Chrome "Slow 3G", empty cache): farmer 9.2 s → 6.9 s, MAO 9.0 s → 6.9 s; load event 16 s →
 * 13.6 s. What this pins: fewer and smaller files before the first paint (three stylesheets and one small script, the
 * loader in the page, display-size header images), the big libraries fetched after it (Bootstrap's script, Alpine,
 * axios), charts and maps only when wanted, and every built file stored pre-compressed (Brotli 11 / gzip 9).
 */
class SlowNetworkTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function dashboards(): array
    {
        return [
            'farmer.dashboard' => (string) $this->actingAs(User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]))
                ->get(route('farmer.dashboard'))->assertOk()->getContent(),
            'mao.dashboard' => (string) $this->actingAs(User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]))
                ->get(route('mao.dashboard'))->assertOk()->getContent(),
        ];
    }

    public function test_the_dashboards_wait_for_three_stylesheets_and_one_script_only(): void
    {
        foreach ($this->dashboards() as $page => $html) {
            preg_match_all('/<link rel="stylesheet" href="[^"]*\/build\/[^"]+"/', $html, $styles);
            preg_match_all('/<script type="module" src="[^"]*\/build\/[^"]+"/', $html, $scripts);
            $this->assertCount(3, $styles[0], "{$page}: app.css, shell-bundle.css and one late bundle");
            $this->assertStringContainsString('late-bundle-accounts', implode(' ', $styles[0]), $page);
            $this->assertCount(1, $scripts[0], "{$page}: only app.js");
            // The loader is written into the page: no extra files that held it up.
            $this->assertDoesNotMatchRegularExpression('#(href|src)="[^"]*iclimate-loader\.(css|js)#', $html, $page);
            $this->assertStringContainsString('window.iClimateLoader', $html, $page);
        }
    }

    public function test_the_header_images_are_display_size_copies(): void
    {
        foreach ($this->dashboards() as $page => $html) {
            $this->assertStringContainsString(asset('images/mao-lian-seal-96.webp'), $html, $page);
            $this->assertStringContainsString(asset('images/iclimate-logo-96.webp'), $html, $page);
            $this->assertStringNotContainsString(asset('images/mao-lian-seal.png'), $html, $page);
        }
        foreach (['mao-lian-seal-96.webp' => [96, 96], 'iclimate-logo-96.webp' => [96, 77], 'climora-ai-icon-128.webp' => [128, 128]] as $file => [$w, $h]) {
            $path = public_path('images/'.$file);
            $this->assertFileExists($path);
            $this->assertLessThan(8 * 1024, filesize($path), $file);
            [$width, $height] = getimagesize($path);
            $this->assertSame([$w, $h], [$width, $height], $file);
        }
        // The landing page, print and mail keep the full-size seal.
        $this->assertFileExists(public_path('images/mao-lian-seal.png'));
    }

    public function test_the_big_libraries_and_the_charts_and_maps_load_after_the_first_paint(): void
    {
        $app = (string) file_get_contents(resource_path('js/app.js'));
        $boot = (string) file_get_contents(resource_path('js/bootstrap.js'));

        $this->assertStringContainsString("import('bootstrap/dist/js/bootstrap.bundle.min.js');", $app);
        $this->assertStringNotContainsString("import 'bootstrap/dist/js/bootstrap.bundle.min.js';", $app);
        $this->assertStringContainsString("import('@alpinejs/csp').then(({ default: Alpine }) => {", $app);
        $this->assertStringNotContainsString("import Alpine from '@alpinejs/csp';", $app);
        $this->assertStringContainsString("import('axios').then(({ default: axios }) => {", $boot);
        $this->assertStringNotContainsString("import axios from 'axios';", $boot);

        // Charts and maps: when one is about to come into view, or after the page has loaded; side by side.
        $this->assertStringContainsString("new IntersectionObserver((entries) => { if (entries.some((entry) => entry.isIntersecting)) go(); }, { rootMargin: '300px' });", $app);
        $this->assertStringContainsString("window.addEventListener('load', afterLoad, { once: true });", $app);
        $this->assertStringContainsString('if (await whenVisualWanted(chartSelector)) {', $app);
        $this->assertStringContainsString('if (await whenVisualWanted(leafletSelector)) {', $app);
        $this->assertStringContainsString('await Promise.all([loadCharts(), runMapModules()]);', $app);
    }

    public function test_built_files_are_stored_compressed_and_sent_as_they_are(): void
    {
        $vite = (string) file_get_contents(base_path('vite.config.js'));
        $this->assertStringContainsString('[zlib.BROTLI_PARAM_QUALITY]: 11', $vite);
        $this->assertStringContainsString('gzipSync(data, { level: 9 })', $vite);
        $this->assertStringContainsString('precompress(),', $vite);

        $apache = (string) file_get_contents(base_path('deploy/apache/httpd-iclimate.conf'));
        $this->assertStringContainsString('LoadModule brotli_module modules/mod_brotli.so', $apache);
        $this->assertStringContainsString('RewriteRule "^(.+\.(css|js|svg|json))$" "$1.br" [L]', $apache);
        $this->assertStringContainsString('Header set Content-Encoding br', $apache);
        $this->assertStringContainsString('AddOutputFilterByType BROTLI_COMPRESS text/html', $apache);

        $this->assertStringContainsString('gzip_static on;', (string) file_get_contents(base_path('deploy/nginx/iclimate.conf')));
    }

    /**
     * The loader's style and script are inlined into every page. Their text must not open a "tag" that never closes
     * (a less-than sign before a letter, = or a quote), or the page's own words vanish when tags are stripped
     * (assertSeeText, screen-reader text tools). They must not carry form markup like type="radio" either.
     */
    public function test_the_inlined_loader_keeps_the_page_text_intact(): void
    {
        foreach (['js/iclimate-loader.js', 'css/iclimate-loader.css'] as $file) {
            $code = (string) file_get_contents(public_path($file));
            $this->assertStringEndsWith('after the loader', strip_tags('<script>'.$code.'</script>after the loader'), $file);
            $this->assertStringNotContainsString('type="radio"', $code, $file);
        }
    }
}
