<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\Pwa;
use Tests\TestCase;

/**
 * The panel as an installable app: the manifest comes from the brand settings, the icons are square copies of the logo, and the service worker keeps
 * nothing in a cache (no panel page and no private data is ever stored by it).
 */
class PwaTest extends TestCase
{
    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    public function test_the_manifest_is_the_panel_as_a_standalone_app_with_both_icon_sizes(): void
    {
        $icons = ['192' => '/pwa-icon/192.png', '512' => '/pwa-icon/512.png'];
        $manifest = Pwa::manifest('App Go Panel With A Long Name', '/admin', true, $icons, '/p.svg', '#2563eb', '#eef2f7', 'ar', 'rtl');

        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/admin', $manifest['start_url']);
        $this->assertSame('/admin', $manifest['scope']);
        $this->assertSame('App Go Panel With A Long Name', $manifest['name']);
        $this->assertSame('App Go Panel', $manifest['short_name']);
        $this->assertSame(['192x192', '512x512'], array_column($manifest['icons'], 'sizes'));
        $this->assertSame(['image/png', 'image/png'], array_column($manifest['icons'], 'type'));
        $this->assertSame('rtl', $manifest['dir']);

        $neutral = Pwa::manifest('', '/admin', false, [], '/p.svg', '#2563eb', '#eef2f7', 'en', 'ltr');
        $this->assertSame('App Go', $neutral['name'], 'no brand yet: the product name, never an empty name');
        $this->assertSame([['src' => '/p.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any']], $neutral['icons']);
    }

    public function test_the_manifest_is_public_and_answers_with_the_manifest_type(): void
    {
        $response = $this->get('/manifest.json');

        $response->assertOk();
        $this->assertStringContainsString('application/manifest+json', (string) $response->headers->get('Content-Type'));
        $json = $response->json();
        $this->assertSame('standalone', $json['display']);
        $this->assertStringStartsWith('/', $json['start_url']);
        $this->assertSame(rtrim($json['start_url'], '/'), $json['scope']);
        $this->assertNotSame('', $json['name']);
    }

    public function test_an_icon_is_the_logo_made_square_at_the_asked_size_and_nothing_else_is_made(): void
    {
        $square = Pwa::square($this->png(300, 100), 192);
        $this->assertNotNull($square);
        $info = getimagesizefromstring($square);
        $this->assertSame([192, 192], [$info[0], $info[1]]);
        $this->assertSame(IMAGETYPE_PNG, $info[2]);

        $this->assertNull(Pwa::square($this->png(300, 100), 100), 'only the two installable sizes');
        $this->assertNull(Pwa::square('<svg xmlns="http://www.w3.org/2000/svg"/>', 192), 'an svg or a broken file is not resized: the caller sends the original');
        $this->assertNull(Pwa::square(str_repeat('x', 5_000_001), 512), 'a huge file is not decoded on a request');
    }

    public function test_the_service_worker_keeps_nothing_in_a_cache(): void
    {
        $worker = (string) file_get_contents(public_path('pwa-sw.js'));
        $code = preg_replace('~/\*.*?\*/~s', '', $worker) ?? $worker;

        foreach (['caches.open', 'cache.put', 'cache.add', 'respondWith', 'importScripts'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $code, 'the worker must not ' . $forbidden);
        }
        $this->assertStringContainsString('caches.delete', $code, 'a cache an older version made is removed');
    }

    public function test_the_banner_hides_in_the_installed_app_and_follows_the_schedule(): void
    {
        $js = (string) file_get_contents(public_path('js/panel-kit.js'));

        $this->assertStringContainsString("matchMedia('(display-mode: standalone)').matches", $js);
        $this->assertStringContainsString('window.navigator.standalone === true', $js);
        $this->assertStringContainsString("window.addEventListener('beforeinstallprompt'", $js);
        $this->assertStringContainsString("outcome !== 'accepted'", $js);
        $this->assertStringNotContainsString('quiet', $js, 'the quiet-days setting is gone');
        $this->assertStringNotContainsString('quiet-days', (string) file_get_contents(resource_path('views/components/panel/install-banner.blade.php')));
        $this->assertStringContainsString('!/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua)', $js);

        $ar = json_decode((string) file_get_contents(resource_path('lang/ar.json')), true);
        foreach (['Install the app', 'Share', 'Add to Home Screen', 'Install', 'Not now', 'Open the panel from your home screen or desktop, in its own window.'] as $key) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) ($ar[$key] ?? ''), $key);
        }
    }

    /** the schedule is a pure function of (day since first shown, day it last showed): 5 = every visit, 6-15 = once a day, 16+ = every 5 days */
    public function test_the_banner_schedule_at_its_boundaries(): void
    {
        $js = (string) file_get_contents(public_path('js/panel-kit.js'));
        $this->assertSame(1, preg_match('#/\* installDue:start[^*]*\*/(.*?)/\* installDue:end \*/#s', $js, $m), 'the pure function is marked');
        $cases = [
            [1, 0, true], [5, 4, true], [5, 5, true],
            [6, 5, true], [6, 6, false],
            [10, 10, false], [10, 9, true],
            [15, 14, true], [15, 15, false],
            [16, 15, false], [16, 0, true],
            [19, 15, false], [20, 15, true], [20, 19, false], [21, 16, true],
        ];
        $script = $m[1] . 'const out = ' . json_encode($cases) . '.map(([d, l]) => installDue(d, l)); process.stdout.write(JSON.stringify(out));';
        $result = new \Symfony\Component\Process\Process(['node', '-e', $script]);
        $result->run();
        $this->assertSame(0, $result->getExitCode(), $result->getErrorOutput());
        $this->assertSame(array_column($cases, 2), json_decode($result->getOutput(), true));
    }
}
