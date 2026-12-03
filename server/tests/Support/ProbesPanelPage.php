<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Lays markup out in a real headless Chrome over what the panel serves, in the page's order: css-pre + css-base, the theme tokens view, the css-ui
 * bundle of public/build/panel/manifest.json, and (when asked) scripts (a bundle, or one source file such as public/js/panel-kit.js); then runs `$probe` (a JS function expression, may be
 * async) at each width through tests/js/panel_page_probe.mjs and returns [width => what it returned]. Any other URL answers 404 (a picture fails).
 * A test that uses it carries #[Group('needs:browser')]: tools/test-groups.php leaves the group out of a run on a machine without node and
 * Chrome/Chromium (tools/lib/test-needs.php test_needs_browser(): CHROME_PATH, the Windows install, chromium / google-chrome on the PATH), so it is
 * not run there rather than skipped (phpunit.xml has failOnSkipped). The skip below is the second line of defence, as for a feature's group.
 * REQUIRE_BROWSER_TESTS=1 (a run that must measure, such as the nightly CI) keeps the group in and turns a missing browser into a failure.
 */
trait ProbesPanelPage
{
    /** @param list<string> $scripts to run after the markup: a bundle of the manifest ('head-js') or a file ('public/js/panel-kit.js') */
    protected function probePanelPage(string $body, string $probe, string $widths, array $scripts = [], string $dir = 'ltr'): array
    {
        require_once base_path('tools/lib/test-needs.php');
        $chrome = \test_needs_browser();
        if ($chrome === null) {
            $why = 'needs:browser - node and Chrome/Chromium are not on this machine (set CHROME_PATH, or put chromium / google-chrome on the PATH)';
            getenv('REQUIRE_BROWSER_TESTS') === '1' ? $this->fail('REQUIRE_BROWSER_TESTS=1 but ' . $why) : $this->markTestSkipped($why);
        }

        $bundles = json_decode((string) file_get_contents(public_path('build/panel/manifest.json')), true)['bundles'];
        $read = fn (string $b) => (string) file_get_contents(str_starts_with($b, 'public/') ? base_path($b) : public_path('build/panel/' . $bundles[$b]['file']));
        $css = fn (string $b) => '<style>' . $read($b) . '</style>';
        $js = implode('', array_map(fn (string $b) => '<script>' . str_replace('</script', '<\/script', $read($b)) . '</script>', $scripts));
        $html = '<!doctype html><html lang="' . ($dir === 'rtl' ? 'ar' : 'en') . '" dir="' . $dir . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . $css('css-pre') . $css('css-base') . view('css.theme-tokens')->render() . $css('css-ui')
            . '</head><body style="margin:0;padding:16px">' . $body . $js . '<script>window.__probe = () => (' . $probe . ')();</script></body></html>';

        $file = storage_path('framework/testing/panel-probe-' . getmypid() . '-' . substr(md5($body . $probe), 0, 8) . '.html');
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, $html);
        try {
            $raw = (string) shell_exec('node ' . escapeshellarg(base_path('tests/js/panel_page_probe.mjs')) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg($widths) . ' ' . escapeshellarg($chrome) . ' 2>&1');
        } finally {
            @unlink($file);
        }
        $out = json_decode($raw, true);
        $this->assertIsArray($out, 'the probe printed no JSON: ' . substr($raw, 0, 300));
        $this->assertArrayNotHasKey('error', $out, (string) ($out['error'] ?? ''));
        foreach ($out as $w => $v) {
            $this->assertIsArray($v, "the probe at {$w}px returned nothing");
            $this->assertArrayNotHasKey('error', $v, 'the probe threw at ' . $w . 'px: ' . (is_array($v) ? (string) ($v['error'] ?? '') : ''));
        }

        return $out;
    }
}
