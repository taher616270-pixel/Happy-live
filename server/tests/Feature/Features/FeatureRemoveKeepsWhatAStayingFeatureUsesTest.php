<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureRemover;
use App\Features\PanelMenuGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/**
 * A feature that took an add-on in (the charisma inside the rooms) carries the add-on's switch in legacy_switches and declares, or records, its
 * menu page. Removing the old add-on must not close that switch nor delete that menu row and its role links while the feature that took them
 * in stays: its customers would lose the feature and its admins the page. What only the add-on uses still goes, as before.
 *
 * With --cascade the parent and the add-on go together and nothing is left. A feature later in the cascade still counts as staying until its own
 * step, so a cascade that stops half-way leaves it installed with its switch and its page.
 */
final class FeatureRemoveKeepsWhatAStayingFeatureUsesTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PanelMenuGate::useDefault(null);
        $this->root = sys_get_temp_dir() . '/feature-remove-shared-' . bin2hex(random_bytes(5));
        mkdir($this->root, 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** @param array<string,mixed> $extra */
    private function module(string $dir, string $slug, array $menu, array $extra = []): void
    {
        mkdir($this->root . '/Modules/' . $dir, 0777, true);
        file_put_contents($this->root . '/Modules/' . $dir . '/feature.json', json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'slots' => ['panel_menu' => [['title' => strtoupper($slug) . ' Section', 'icon' => 'fa-flask', 'children' => $menu]], 'panel_permissions' => [['key' => "{$slug}.view"]]],
        ] + $extra));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/' . $dir);
    }

    private function install(string $slug): void
    {
        $installer = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
        $plan = $installer->plan($slug);
        $this->assertSame([], $plan['errors']);
        $installer->apply($plan);
    }

    private function remover(): FeatureRemover
    {
        return new FeatureRemover($this->root . '/Modules', $this->root . '/modules_statuses.json', $this->root . '/features.php');
    }

    private function menuId(string $uri): ?int
    {
        $id = DB::table('admin_menu')->where('uri', $uri)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** the old add-on (switch rmold.sw, the levels page and a page of its own), and the feature that took it in */
    private function twoFeatures(bool $parentDeclaresThePage): int
    {
        $this->module('RmOld', 'rmold', [
            ['title' => 'Levels', 'uri' => 'rmshared/levels', 'permission' => 'rmold.view'],
            ['title' => 'Old only', 'uri' => 'rmold/only', 'permission' => 'rmold.view'],
        ], ['app_switch' => 'rmold.sw']);
        $this->module('RmParent', 'rmparent', array_values(array_filter([
            ['title' => 'Rooms', 'uri' => 'rmparent/home', 'permission' => 'rmparent.view'],
            $parentDeclaresThePage ? ['title' => 'Levels', 'uri' => 'rmshared/levels', 'permission' => 'rmold.view'] : null,
        ])), ['legacy_switches' => ['rmold.sw']]);

        $this->install('rmold');
        $this->install('rmparent');
        DB::table('app_features')->where('slug', 'rmold.sw')->update(['status' => 1]);

        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => 'rm shared role', 'slug' => 'rm-shared-role-' . bin2hex(random_bytes(3)), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['rmshared/levels', 'rmold/only'] as $uri) {
            $this->assertNotNull($this->menuId($uri), "{$uri} was planted");
            DB::table('admin_role_menu')->insert(['role_id' => $roleId, 'menu_id' => $this->menuId($uri)]);
        }

        return $roleId;
    }

    public function test_removing_the_old_add_on_keeps_the_switch_and_the_page_the_staying_feature_declares(): void
    {
        $roleId = $this->twoFeatures(true);
        $levels = $this->menuId('rmshared/levels');

        $plan = $this->remover()->plan('rmold');
        $done = $this->remover()->apply('rmold', false);

        $this->assertSame([], $done['closed'], 'nothing was closed');
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'rmold.sw')->value('status'), 'the switch the staying feature carries in legacy_switches stays open');
        $this->assertSame($levels, $this->menuId('rmshared/levels'), 'the page the staying feature declares stays, the same row');
        $this->assertTrue(DB::table('admin_role_menu')->where(['role_id' => $roleId, 'menu_id' => $levels])->exists(), 'and so does its role link');
        $this->assertNull($this->menuId('rmold/only'), 'the page only the add-on had is gone, as before');
        $this->assertFalse(DB::table('feature_panel_rows')->where('feature_slug', 'rmold')->exists(), 'nothing is recorded for the removed add-on');
        // the behaviour above first, the plan's key last: a tree without the key fails on what happens to the switch and the page
        $this->assertSame('rmparent', $plan['steps']['rmold']['switch_kept_for'] ?? null, 'the dry-run says whose switch it still is');
    }

    public function test_a_page_the_staying_feature_only_recorded_stays_too(): void
    {
        $roleId = $this->twoFeatures(false);
        $levels = $this->menuId('rmshared/levels');
        // what a migration of the feature that took the add-on in writes: the existing row is now its own
        DB::table('feature_panel_rows')->insert(['feature_slug' => 'rmparent', 'kind' => 'menu', 'ref_key' => 'rmshared/levels', 'ref_id' => $levels, 'created_at' => now()]);

        $this->remover()->apply('rmold', false);

        $this->assertSame($levels, $this->menuId('rmshared/levels'));
        $this->assertTrue(DB::table('admin_role_menu')->where(['role_id' => $roleId, 'menu_id' => $levels])->exists());
        $this->assertNull($this->menuId('rmold/only'));
    }

    public function test_a_switch_nobody_else_carries_still_closes(): void
    {
        $this->module('RmOld', 'rmold', [['title' => 'Old only', 'uri' => 'rmold/only', 'permission' => 'rmold.view']], ['app_switch' => 'rmold.sw']);
        $this->module('RmParent', 'rmparent', [['title' => 'Rooms', 'uri' => 'rmparent/home', 'permission' => 'rmparent.view']]);
        $this->install('rmold');
        $this->install('rmparent');
        DB::table('app_features')->where('slug', 'rmold.sw')->update(['status' => 1]);

        $plan = $this->remover()->plan('rmold');
        $done = $this->remover()->apply('rmold', false);

        $this->assertSame(['rmold.sw'], $done['closed']);
        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'rmold.sw')->value('status'));
        $this->assertNull($this->menuId('rmold/only'));
        $this->assertArrayHasKey('switch_kept_for', $plan['steps']['rmold']);
        $this->assertNull($plan['steps']['rmold']['switch_kept_for']);
    }

    /** the parent installed first, the add-on requiring it (so --cascade from the parent removes the add-on first, then the parent) */
    private function addOnOfTheParent(): int
    {
        $this->module('RmParent', 'rmparent', [
            ['title' => 'Rooms', 'uri' => 'rmparent/home', 'permission' => 'rmparent.view'],
            ['title' => 'Levels', 'uri' => 'rmshared/levels', 'permission' => 'rmparent.view'],
        ], ['legacy_switches' => ['rmold.sw']]);
        $this->module('RmOld', 'rmold', [
            ['title' => 'Levels', 'uri' => 'rmshared/levels', 'permission' => 'rmold.view'],
            ['title' => 'Old only', 'uri' => 'rmold/only', 'permission' => 'rmold.view'],
        ], ['app_switch' => 'rmold.sw', 'requires' => ['rmparent@^1']]);
        $this->install('rmparent');
        $this->install('rmold');
        DB::table('app_features')->whereIn('slug', ['rmold.sw', 'rmparent'])->update(['status' => 1]);

        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => 'rm cascade role', 'slug' => 'rm-cascade-role-' . bin2hex(random_bytes(3)), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['rmshared/levels', 'rmold/only', 'rmparent/home'] as $uri) {
            $this->assertNotNull($this->menuId($uri), "{$uri} was planted");
            DB::table('admin_role_menu')->insert(['role_id' => $roleId, 'menu_id' => $this->menuId($uri)]);
        }

        return $roleId;
    }

    public function test_a_cascade_that_removes_the_parent_and_the_add_on_leaves_nothing_of_either(): void
    {
        $this->addOnOfTheParent();

        $plan = $this->remover()->plan('rmparent', true);
        $this->assertSame(['rmold', 'rmparent'], $plan['order'], 'the add-on first, then the parent');

        $done = $this->remover()->apply('rmparent', true);

        $this->assertSame(['rmold', 'rmparent'], $done['removed']);
        $this->assertEqualsCanonicalizing(['rmold.sw', 'rmparent'], $done['closed']);
        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'rmold.sw')->value('status'), 'the shared switch is closed by the end');
        foreach (['rmshared/levels', 'rmold/only', 'rmparent/home'] as $uri) {
            $this->assertNull($this->menuId($uri), "{$uri} is gone after the last step");
        }
        $this->assertFalse(DB::table('feature_panel_rows')->whereIn('feature_slug', ['rmold', 'rmparent'])->exists(), 'nothing is recorded for either');
        $this->assertArrayHasKey('switch_kept_for', $plan['steps']['rmold']);
        $this->assertNull($plan['steps']['rmold']['switch_kept_for'], 'a feature of the same plan keeps nothing open');
    }

    public function test_a_cascade_that_stops_before_the_parent_leaves_the_parent_its_switch_and_its_page(): void
    {
        $roleId = $this->addOnOfTheParent();
        $levels = $this->menuId('rmshared/levels');

        // the parent's step fails at its first write (closing a switch it carries, before the query runs: DB::listen fires after the write
        // is done): what is left is what a cascade stopped half-way leaves
        $failing = true;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$failing): void {
            if ($failing && str_contains($sql, 'app_features') && str_starts_with(strtolower(ltrim($sql)), 'update') && array_intersect(['rmold.sw', 'rmparent'], $bindings) !== []) {
                $failing = false;
                throw new RuntimeException('the parent step failed');
            }
        });
        try {
            $this->remover()->apply('rmparent', true);
            $this->fail('the cascade was meant to stop at the parent');
        } catch (RuntimeException $e) {
            $this->assertSame('the parent step failed', $e->getMessage());
        }

        $this->assertNull($this->menuId('rmold/only'), 'the add-on step ran');
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'rmold.sw')->value('status'), 'the switch the parent carries is still open');
        $this->assertSame($levels, $this->menuId('rmshared/levels'), 'the page the parent declares is still there');
        $this->assertTrue(DB::table('admin_role_menu')->where(['role_id' => $roleId, 'menu_id' => $levels])->exists(), 'with its role link');
        $this->assertNotNull($this->menuId('rmparent/home'));
    }
}
