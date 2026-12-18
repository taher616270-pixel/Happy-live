<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\BaseCapabilities;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * UTD Games is sold alone and `games` (not on the market) travels inside its package (`bundles`). The buyer copies `server/` and
 * `bundled/games/server` into Modules/: with both on disk the installer plans `games` first; with the visible feature alone the plan stops.
 * The fixture modules sit in a throw-away folder.
 */
final class BundledFeatureInstallsFromItsPackageTest extends TestCase
{
    use DatabaseTransactions;
    use UsesAFixtureFeature;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/bundled-feature-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        $this->rm($this->root);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function module(string $dir, string $slug, array $requires, array $extra = []): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode(array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'requires' => $requires,
        ], $extra)));
        FeatureFixture::complete($this->root . "/Modules/{$dir}");
    }

    private function installer(?BaseCapabilities $base = null): FeatureInstaller
    {
        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, FirstPartyCatalogue::none(), null, $base);
    }

    public function test_the_visible_feature_alone_cannot_be_planned_because_the_hidden_one_is_not_on_disk(): void
    {
        $this->module('JtUtdGames', 'jtutdgames', ['base:users@1', 'base:features@1', 'jthidden@^1'], ['bundles' => ['jthidden']]);

        $plan = $this->installer()->plan('jtutdgames');

        $this->assertNotSame([], $plan['errors']);
        $this->assertStringContainsString("requires 'jthidden' which is not on disk", implode(' ', $plan['errors']));
    }

    public function test_with_the_bundled_module_copied_beside_it_the_hidden_one_is_planned_first_and_nothing_else_is_asked(): void
    {
        $this->module('JtUtdGames', 'jtutdgames', ['base:users@1', 'base:features@1', 'jthidden@^1'], ['bundles' => ['jthidden']]);
        $this->module('JtHidden', 'jthidden', ['base:users@1']);

        $plan = $this->installer()->plan('jtutdgames');

        $this->assertSame([], $plan['errors']);
        $this->assertSame(['jthidden', 'jtutdgames'], $plan['order']);
    }

    public function test_a_base_from_before_bundles_stops_with_the_sentence_that_it_must_be_updated_first(): void
    {
        $this->module('JtUtdGames', 'jtutdgames', ['base:users@1', 'base:features@1', 'jthidden@^1'], ['bundles' => ['jthidden']]);
        $this->module('JtHidden', 'jthidden', ['base:users@1']);
        $older = new BaseCapabilities(['users' => 1, 'notifier' => 2]);

        $errors = implode(' ', $this->installer($older)->plan('jtutdgames')['errors']);

        $this->assertStringContainsString('needs features from the base, and this base has no such component. Update the base first.', $errors);
        $this->assertSame([], $this->installer(new BaseCapabilities(['users' => 1, 'features' => 1]))->plan('jtutdgames')['errors']);
    }
}
