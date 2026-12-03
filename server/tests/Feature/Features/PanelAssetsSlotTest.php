<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Admin\Support\FeaturePanelAssets;
use App\Features\FeatureRegistry;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use Tests\TestCase;

/** slots.panel_assets: a feature's own panel css/js, validated at the manifest and loaded by the base for enabled features only. */
final class PanelAssetsSlotTest extends TestCase
{
    private string $root;

    /** @var list<string> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/panel-assets-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->made as $f) {
            @unlink($f);
        }
        foreach (glob($this->root . '/Modules/*/feature.json') ?: [] as $f) {
            @unlink($f);
            @rmdir(dirname($f));
        }
        @unlink($this->root . '/modules_statuses.json');
        @rmdir($this->root . '/Modules');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function publicFile(string $path): void
    {
        $abs = public_path($path);
        file_put_contents($abs, '/* test */');
        $this->made[] = $abs;
    }

    private function registry(array $features): FeatureRegistry
    {
        $statuses = [];
        foreach ($features as $dir => [$slug, $assets, $enabled]) {
            mkdir($this->root . '/Modules/' . $dir, 0777, true);
            file_put_contents($this->root . '/Modules/' . $dir . '/feature.json', json_encode([
                'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
                'slots' => ['panel_assets' => $assets],
            ]));
            $statuses[$dir] = $enabled;
        }
        file_put_contents($this->root . '/modules_statuses.json', json_encode($statuses));

        return new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json', null, [], FirstPartyCatalogue::none());
    }

    private function codes(array $assets): array
    {
        $m = ['contract' => '2.1', 'slug' => 'pa_one', 'kind' => 'feature', 'version' => '1.0.0', 'slots' => ['panel_assets' => $assets]];
        $v = (new FeatureValidator(null, FirstPartyCatalogue::none(), false))->validate($m);

        return array_values(array_filter(array_map(fn ($x) => $x['code'] . ' ' . $x['path'], $v), fn ($s) => str_contains($s, 'panel_assets') || str_contains($s, 'slot')));
    }

    public function test_enabled_feature_files_are_in_the_page_and_a_disabled_one_is_not(): void
    {
        $tag = 'pa_' . bin2hex(random_bytes(3));
        $this->publicFile("css/{$tag}-on.css");
        $this->publicFile("js/{$tag}-on.js");
        $this->publicFile("css/{$tag}-off.css");
        $r = $this->registry([
            'PaOn' => ['pa_on', ['css' => ["css/{$tag}-on.css"], 'js' => ["js/{$tag}-on.js"]], true],
            'PaOff' => ['pa_off', ['css' => ["css/{$tag}-off.css"]], false],
        ]);

        $css = (string) FeaturePanelAssets::tags('css', $r);
        $js = (string) FeaturePanelAssets::tags('js', $r);

        $this->assertStringContainsString("css/{$tag}-on.css?v=", $css);
        $this->assertStringContainsString("js/{$tag}-on.js?v=", $js);
        $this->assertStringNotContainsString("{$tag}-off", $css . $js, 'a switched-off feature loads none of its files');
    }

    public function test_a_file_two_features_name_loads_once_and_an_unpublished_file_is_skipped(): void
    {
        $tag = 'pa_' . bin2hex(random_bytes(3));
        $this->publicFile("css/{$tag}.css");
        $r = $this->registry([
            'PaA' => ['pa_a', ['css' => ["css/{$tag}.css", "css/{$tag}-missing.css"]], true],
            'PaB' => ['pa_b', ['css' => ["css/{$tag}.css"]], true],
        ]);

        $this->assertSame(["css/{$tag}.css"], FeaturePanelAssets::paths('css', $r));
    }

    public function test_the_layout_carries_the_loader_after_the_bundles(): void
    {
        $view = file_get_contents(resource_path('views/vendor/admin/index.blade.php'));

        $this->assertGreaterThan(strpos($view, 'Admin::css()'), strpos($view, "FeaturePanelAssets::tags('css')"));
        $this->assertGreaterThan(strpos($view, 'Admin::js()'), strpos($view, "FeaturePanelAssets::tags('js')"));
    }

    /** @dataProvider badPaths */
    public function test_the_validator_refuses(string $type, string $path): void
    {
        $codes = $this->codes([$type => [$path]]);

        $this->assertNotSame([], $codes, "{$path} must be refused");
        $this->assertStringContainsString('panel_assets', $codes[0]);
    }

    public static function badPaths(): array
    {
        return [
            'parent folder' => ['css', '../x.css'],
            'parent inside' => ['css', 'a/../../x.css'],
            'link' => ['js', 'https://cdn.example.com/x.js'],
            'protocol relative' => ['js', '//cdn.example.com/x.js'],
            'absolute' => ['css', '/etc/x.css'],
            'wrong extension' => ['js', 'js/x.php'],
            'css in js' => ['js', 'css/x.css'],
            'query' => ['css', 'css/x.css?v=1'],
        ];
    }

    public function test_the_validator_accepts_plain_paths_and_refuses_unknown_keys(): void
    {
        $this->assertSame([], $this->codes(['css' => ['css/animated-media.css'], 'js' => ['js/animated-media.js']]));
        $this->assertNotSame([], $this->codes(['html' => ['x.html']]));
    }
}
