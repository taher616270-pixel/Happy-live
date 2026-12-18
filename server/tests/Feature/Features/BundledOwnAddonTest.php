<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * A feature that ships its OWN add-on (Live -> live_beauty, Wallet -> levels_charge) lists it in `bundles` with no `requires` (the add-on requires its
 * parent, so the parent cannot require it). The validator needs the child in a neighbour folder, kind addon, parent = this feature; the installer plans the
 * feature and then its bundled children; removing the feature is refused while the child is installed.
 * Fixture modules live in a throw-away folder with qb_* slugs.
 */
final class BundledOwnAddonTest extends TestCase
{
    use DatabaseTransactions;
    use UsesAFixtureFeature;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/bundled-own-addon-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        $this->rmTree($this->root);
        parent::tearDown();
    }

    private function rmTree(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rmTree($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function module(string $dir, string $slug, array $extra = []): array
    {
        @mkdir($this->root . "/Modules/{$dir}", 0777, true);
        $manifest = array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'requires' => ['base:users@1'],
        ], $extra);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode($manifest));
        FeatureFixture::complete($this->root . "/Modules/{$dir}");

        return $manifest;
    }

    /** the parent that bundles its add-on with no requires on it */
    private function live(array $extra = []): array
    {
        return $this->module('QbLive', 'qb_live', array_merge(['requires' => ['base:users@1', 'base:features@1'], 'bundles' => ['qb_beauty']], $extra));
    }

    private function beauty(string $parent = 'qb_live', string $kind = 'addon'): void
    {
        $this->module('QbBeauty', 'qb_beauty', ['kind' => $kind, 'parent' => $parent, 'requires' => ['base:users@1']]);
    }

    private function installer(): FeatureInstaller
    {
        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, FirstPartyCatalogue::none());
    }

    private function codes(array $manifest, string $dir = 'QbLive'): array
    {
        return array_column((new FeatureValidator($this->root . "/Modules/{$dir}"))->validate($manifest), 'code');
    }

    // ---------------------------------------------------------------- the validator

    public function test_an_own_addon_in_bundles_needs_no_requires(): void
    {
        $m = $this->live();
        $this->beauty();

        $codes = $this->codes($m);

        $this->assertNotContains('bundle_not_required', $codes);
        $this->assertNotContains('bundle_parent_mismatch', $codes);
        $this->assertNotContains('bad_bundles', $codes);
    }

    public function test_an_addon_of_another_feature_in_bundles_is_a_parent_mismatch(): void
    {
        $m = $this->live();
        $this->module('QbOther', 'qb_other');
        $this->beauty('qb_other');

        $violations = (new FeatureValidator($this->root . '/Modules/QbLive'))->validate($m);

        $this->assertContains('bundle_parent_mismatch', array_column($violations, 'code'));
        $this->assertStringContainsString("'qb_beauty' is an add-on of 'qb_other', not of 'qb_live'", implode(' ', array_column($violations, 'message')));
    }

    public function test_the_child_must_be_on_disk_and_an_addon_or_it_is_not_required_and_not_bundlable(): void
    {
        $m = $this->live();

        $this->assertContains('bundle_not_required', $this->codes($m), 'no neighbour folder with the child');

        $this->beauty('qb_live', 'feature');
        $this->assertContains('bundle_not_required', $this->codes($m), 'a plain feature is bundled with requires only');
    }

    public function test_a_required_bundled_unit_is_as_before_and_needs_no_neighbour_check(): void
    {
        $this->module('QbGames', 'qb_games');
        $m = $this->module('QbHost', 'qb_host', ['requires' => ['base:users@1', 'base:features@1', 'qb_games@^1'], 'bundles' => ['qb_games']]);

        $this->assertNotContains('bundle_not_required', $this->codes($m, 'QbHost'));
    }

    // ---------------------------------------------------------------- the installer

    public function test_the_plan_of_the_parent_is_the_parent_then_its_bundled_child(): void
    {
        $this->live();
        $this->beauty();

        $plan = $this->installer()->plan('qb_live');

        $this->assertSame([], $plan['errors']);
        $this->assertSame(['qb_live', 'qb_beauty'], $plan['order']);
    }

    public function test_a_child_that_is_not_bundled_is_not_installed_with_its_parent(): void
    {
        $this->module('QbLive', 'qb_live', ['requires' => ['base:users@1']]);
        $this->beauty();

        $plan = $this->installer()->plan('qb_live');

        $this->assertSame(['qb_live'], $plan['order']);
    }

    public function test_the_plan_of_the_child_alone_installs_its_parent_first_and_is_no_cycle(): void
    {
        $this->live();
        $this->beauty();

        $plan = $this->installer()->plan('qb_beauty');

        $this->assertSame([], $plan['errors']);
        $this->assertSame(['qb_live', 'qb_beauty'], $plan['order']);
    }

    public function test_a_parent_with_two_children_installs_one_alone_without_the_other(): void
    {
        $this->module('QbLive', 'qb_live', ['requires' => ['base:users@1', 'base:features@1'], 'bundles' => ['qb_beauty', 'qb_two']]);
        $this->beauty();
        $this->module('QbTwo', 'qb_two', ['kind' => 'addon', 'parent' => 'qb_live', 'requires' => ['base:users@1']]);

        $this->assertSame(['qb_live', 'qb_beauty'], $this->installer()->plan('qb_beauty')['order'], 'one add-on alone');
        $this->assertSame(['qb_live', 'qb_two'], $this->installer()->plan('qb_two')['order']);
        $this->assertSame(['qb_live', 'qb_beauty', 'qb_two'], $this->installer()->plan('qb_live')['order'], 'the parent brings both');
    }

    // ---------------------------------------------------------------- feature:upgrade

    public function test_upgrading_a_client_that_has_the_parent_does_not_install_its_bundled_child(): void
    {
        $this->fixtureFeature('QbLive', 'qb_live', on: true, manifest: ['requires' => ['base:users@1', 'base:features@1'], 'bundles' => ['qb_beauty']]);
        $this->fixtureFeature('QbBeauty', 'qb_beauty', on: false, manifest: ['kind' => 'addon', 'parent' => 'qb_live', 'requires' => ['base:users@1']]);
        DB::table('app_features')->insert(['name' => 'qb_live', 'slug' => 'qb_live', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $buffer = new BufferedOutput();
        $exit = \Illuminate\Support\Facades\Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $buffer);

        $this->assertSame(0, $exit, $buffer->fetch());
        $this->assertSame(0, DB::table('app_features')->where('slug', 'qb_beauty')->count(), 'no switch row for the child');
        $this->assertFalse(json_decode((string) file_get_contents($this->fixtureStatuses), true)['QbBeauty'], 'the child module stays off');
    }
    // ---------------------------------------------------------------- feature:remove

    public function test_removing_the_parent_is_refused_while_its_bundled_child_is_installed(): void
    {
        $this->fixtureFeature('QbLive', 'qb_live', on: true, manifest: ['requires' => ['base:users@1', 'base:features@1'], 'bundles' => ['qb_beauty']]);
        $this->fixtureFeature('QbBeauty', 'qb_beauty', on: true, manifest: ['kind' => 'addon', 'parent' => 'qb_live', 'requires' => ['base:users@1']]);
        foreach (['qb_live', 'qb_beauty'] as $s) {
            DB::table('app_features')->insert(['name' => $s, 'slug' => $s, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        $buffer = new BufferedOutput();
        $exit = \Illuminate\Support\Facades\Artisan::call('feature:remove', ['feature' => 'qb_live'], $buffer);
        $out = $buffer->fetch();

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString("cannot remove 'qb_live': qb_beauty cannot work without it", $out);
    }
}
