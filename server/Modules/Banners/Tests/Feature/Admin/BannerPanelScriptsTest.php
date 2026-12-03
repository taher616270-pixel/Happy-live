<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Admin;

use PHPUnit\Framework\TestCase;

/**
 * The banner screens' behaviour lives in the feature's own JS files (slots.panel_assets), not in Admin::script from PHP:
 * the controllers inject nothing, every file the manifest names exists, and the carousel form script (run in node against a fake page)
 * shows the Country picker only for a carousel shown in a country and survives a page without the picker.
 */
final class BannerPanelScriptsTest extends TestCase
{
    private function module(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_the_controllers_inject_no_script_or_style(): void
    {
        foreach (glob($this->module() . '/Admin/Controllers/*.php') as $file) {
            $this->assertDoesNotMatchRegularExpression('/Admin::(style|script|css|js)\(/', (string) file_get_contents($file), basename($file));
        }
    }

    public function test_every_asset_of_the_manifest_exists_and_has_no_word_of_its_own(): void
    {
        $manifest = json_decode((string) file_get_contents($this->module() . '/feature.json'), true);
        $files = $manifest['slots']['panel_assets']['js'] ?? [];
        $this->assertNotEmpty($files);
        foreach ($files as $path) {
            $file = $this->module() . '/Resources/public/' . $path;
            $this->assertFileExists($file);
            $this->assertDoesNotMatchRegularExpression('/https?:\/\//', (string) file_get_contents($file), $path . ' loads nothing from outside');
        }
    }

    public function test_the_carousel_form_script_toggles_the_country_picker(): void
    {
        $node = trim((string) @shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node is not installed');
        }
        $payload = json_encode(['script' => file_get_contents($this->module() . '/Resources/public/js/banners-carousel-form.js')]);
        $proc = proc_open([strtok($node, "\r\n"), __DIR__ . '/js/home_carousel_toggle_harness.js'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        fwrite($pipes[0], $payload);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        proc_close($proc);
        $r = json_decode($out, true);

        $this->assertIsArray($r, $out);
        $this->assertSame('block', $r['initialShown']['display']);
        $this->assertSame([['display_at', 'change.bannersForm']], $r['listener']['jq']);
        $this->assertSame('none', $r['afterChange']);
        $this->assertSame('none', $r['initialHidden']['display']);
        $this->assertNull($r['noPicker']['error']);
        $this->assertNull($r['noDisplayAt']['error']);
        $this->assertSame(0, $r['noDisplayAt']['listeners']);
    }
}
