<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** panel:menu-audit: a row whose uri reaches no admin route (open or closed) goes; a closed feature's row, a working row and an external link stay. */
final class PanelMenuAuditTest extends TestCase
{
    use DatabaseTransactions;

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir() . '/menu-audit-' . uniqid();
        mkdir($this->work . '/mods/ClosedThing', 0777, true);
        file_put_contents($this->work . '/mods/ClosedThing/feature.json', json_encode(['slug' => 'closed_thing', 'slots' => ['panel_menu' => [['title' => 'Closed', 'children' => [['title' => 'Only in menu', 'uri' => 'closed-menu-only']]]], 'panel_screens' => [
            ['id' => 'closed-page', 'path' => 'closed-thing-page', 'portals' => ['admin' => [['resource', 'closed-thing-page', ['all_verbs' => 'x']]]]],
        ]]]));
        mkdir($this->work . '/mods/ClosedThing/Routes', 0777, true);
        file_put_contents($this->work . '/mods/ClosedThing/Routes/web.php', "<?php\nRoute::group(['prefix' => config('admin.route.prefix')], function () {\n    Route::get('closed-thing-report', 'X@y');\n});\n");
        file_put_contents($this->work . '/statuses.json', json_encode(['ClosedThing' => false]));
    }

    protected function tearDown(): void
    {
        foreach (array_merge(glob($this->work . '/backups/*') ?: [], glob($this->work . '/mods/ClosedThing/Routes/*') ?: [], glob($this->work . '/mods/ClosedThing/*') ?: [], glob($this->work . '/*') ?: []) as $f) {
            is_file($f) && @unlink($f);
        }
        @rmdir($this->work . '/backups');
        @rmdir($this->work . '/mods/ClosedThing/Routes');
        @rmdir($this->work . '/mods/ClosedThing');
        @rmdir($this->work . '/mods');
        @rmdir($this->work);
        parent::tearDown();
    }

    private function row(int $parent, string $title, ?string $uri): int
    {
        return (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => 900, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function run_(bool $apply, int $exit = 0): void
    {
        $this->artisan('panel:menu-audit', array_filter([
            '--apply' => $apply,
            '--modules-path' => $this->work . '/mods',
            '--statuses-file' => $this->work . '/statuses.json',
            '--backup-dir' => $this->work . '/backups',
        ]))->assertExitCode($exit);
    }

    private function link(int $menu): int
    {
        $role = (int) (DB::table('admin_roles')->value('id') ?? 1);
        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $menu]);

        return $role;
    }

    public function test_dry_run_changes_nothing_and_apply_removes_only_the_dead_rows(): void
    {
        $deadSection = $this->row(0, 'Old section ZZ', null);
        $dead = $this->row($deadSection, 'Old tickets', 'tickets-gone-zz');
        $mixed = $this->row(0, 'Mixed section ZZ', null);
        $deadInMixed = $this->row($mixed, 'Old page', 'room-backgrounds-gone-zz');
        $working = $this->row($mixed, 'Working', 'auth/menu');
        $closedScreen = $this->row($mixed, 'Closed screen', 'closed-thing-page');
        $closedRoute = $this->row($mixed, 'Closed route', 'closed-thing-report?tab=1');
        $external = $this->row($mixed, 'External', 'https://example.test/gone-zz');
        $sectionNoKids = $this->row(0, 'Never had kids ZZ', null);
        $role = $this->link($dead);
        $keptLink = $this->link($working);

        $this->run_(false);
        $this->assertSame(9, DB::table('admin_menu')->whereIn('id', [$deadSection, $dead, $mixed, $deadInMixed, $working, $closedScreen, $closedRoute, $external, $sectionNoKids])->count(), 'dry run deletes nothing');
        $this->assertSame([], glob($this->work . '/backups/*') ?: [], 'dry run writes no backup');

        $this->run_(true);

        $this->assertFalse(DB::table('admin_menu')->whereIn('id', [$dead, $deadInMixed, $deadSection])->exists(), 'the dead rows and the section they emptied go');
        $this->assertSame(6, DB::table('admin_menu')->whereIn('id', [$mixed, $working, $closedScreen, $closedRoute, $external, $sectionNoKids])->count(), 'working, closed-feature, external rows and sections that still hold rows stay');

        $backups = glob($this->work . '/backups/*.json') ?: [];
        $this->assertCount(1, $backups);
        $saved = json_decode((string) file_get_contents($backups[0]), true);
        $ids = array_column($saved['admin_menu'], 'id');
        $this->assertContains($dead, $ids, 'the backup holds the rows as they were before the delete');
        $this->assertContains($working, $ids);
        $this->assertFalse(DB::table('admin_role_menu')->where('menu_id', $dead)->exists(), 'the role link of a deleted row goes with it');
        $this->assertTrue(DB::table('admin_role_menu')->where('menu_id', $working)->exists(), 'the role link of a kept row stays');
        $this->assertContains($dead, array_column($saved['role_menu'], 'menu_id'), 'the backup holds the role link too');

        // --restore puts back what is missing, touches nothing else
        $this->artisan('panel:menu-audit', ['--restore' => $backups[0]])->assertExitCode(0);
        $this->assertTrue(DB::table('admin_menu')->where(['id' => $dead, 'uri' => 'tickets-gone-zz'])->exists());
        $this->assertTrue(DB::table('admin_menu')->where('id', $deadSection)->exists());
        $this->assertTrue(DB::table('admin_role_menu')->where(['menu_id' => $dead, 'role_id' => $role])->exists(), 'the role link is back');
        $this->assertSame(1, DB::table('admin_role_menu')->where('menu_id', $working)->count(), 'a link that was there is not doubled');
        $this->artisan('panel:menu-audit', ['--restore' => $this->work . '/nope.json'])->assertExitCode(1);
    }

    public function test_rows_a_feature_recorded_or_a_closed_manifest_names_are_never_deleted(): void
    {
        $sec = $this->row(0, 'Prefixed ZZ', null);
        $recorded = $this->row($sec, 'Recorded', 'wallet-summary-gone-zz');
        $byManifest = $this->row($sec, 'Manifest only', 'closed-menu-only');
        $dead = $this->row($sec, 'Dead', 'really-gone-zz');
        DB::table('feature_panel_rows')->insert(['feature_slug' => 'zz_feature', 'kind' => 'menu', 'ref_key' => 'wallet-summary-gone-zz', 'ref_id' => $recorded, 'created_at' => now()]);

        $this->run_(true);

        $this->assertTrue(DB::table('admin_menu')->where('id', $recorded)->exists(), 'a row feature_panel_rows records stays');
        $this->assertTrue(DB::table('admin_menu')->where('id', $byManifest)->exists(), 'a row a closed feature.json panel_menu names stays');
        $this->assertFalse(DB::table('admin_menu')->where('id', $dead)->exists());
    }

    public function test_apply_refuses_when_the_router_looks_unloaded_or_too_much_is_dead(): void
    {
        $a = $this->row(0, 'Page A ZZ', 'gone-a-zz');

        $orig = config('admin.route.prefix');
        config(['admin.route.prefix' => 'no-such-prefix-zz']);
        $this->run_(true, 1);
        $this->assertTrue(DB::table('admin_menu')->where('id', $a)->exists(), 'nothing is deleted when even auth/menu leads nowhere');
        config(['admin.route.prefix' => $orig]);

        for ($i = 0; $i < 31; $i++) {
            $this->row(0, 'Bulk ' . $i, 'bulk-gone-zz-' . $i);
        }
        $this->run_(true, 1);
        $this->assertSame(32, DB::table('admin_menu')->where('title', 'like', 'Bulk %')->orWhere('id', $a)->count(), 'more than 30 dead rows is refused whole');
        $this->assertSame([], glob($this->work . '/backups/*') ?: [], 'a refused run writes no backup');
    }
}
