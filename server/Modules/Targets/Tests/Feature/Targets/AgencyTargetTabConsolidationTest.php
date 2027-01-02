<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Models\Admin;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * the old standalone Targets and Unit Target URLs, and the old unit writers.
 *
 * The system, the levels and the unit are each a page of their own (agency-target-system, -levels, -units). The old unit
 * screen was a second writer next to them (a unit price in dollars with no 100% rule, and a system switch) and is retired: its URLs and
 * the old target grid's land on the new pages, a post to the old writers is refused and writes nothing, and their sidebar rows leave an
 * old server's menu (2026_11_18_210000).
 */
class AgencyTargetTabConsolidationTest extends TestCase
{
    use DatabaseTransactions;
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions', 'unit_target_policies', 'unit_target_system_changes', 'settings', 'admin_menu'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();

        Cache::flush();
        Cache::forever('host_agency', 1);

        // A switch that would close hosts' open windows is REFUSED until the operator ticks the confirmation (switchSystem(), by design;
        // the refusal is flashed to the page). This file switches without ticking it, so it needs a database with no open earnings rows:
        // the shared test databases carry 12 committed ones (a suite that does not roll back), and with them every
        // switchToUnit() below was a 302 that changed nothing. Closed inside this test's transaction; the rollback gives them back.
        DB::table('user_target_earnings')->where('is_finished', 0)->update(['is_finished' => 1]);

        $this->platformAdmin = $this->adminWithRole('administrator');
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();

        parent::tearDown();
    }

    private function adminWithRole(string $roleSlug, array $slugs = []): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i214_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'proof',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($roleSlug);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        return Admin::findOrFail($id);
    }

    public function test_the_old_target_page_lands_on_the_levels(): void
    {
        foreach (['/admin/targets', '/admin/targets?embed=1'] as $url) {
            $this->actingAs($this->platformAdmin, 'admin')->get($url)->assertRedirect(admin_url('agency-target-levels'));
        }
    }

    public function test_the_old_unit_screen_lands_on_the_units_page(): void
    {
        foreach (['/admin/unit-target', '/admin/unit-target?embed=1', '/admin/unit-target/create'] as $url) {
            $this->actingAs($this->platformAdmin, 'admin')->get($url)->assertRedirect(admin_url('agency-target-units'));
        }
    }

    public function test_a_non_platform_admin_is_refused_on_the_old_unit_screen(): void
    {
        $employee = $this->adminWithRole('i214-employee-' . uniqid(), ['agencies.browse-target-settings']);

        $this->actingAs($employee, 'admin')->get('/admin/unit-target?embed=1')->assertStatus(403);
    }

    public function test_a_post_to_the_old_unit_form_writes_nothing(): void
    {
        $before = UnitTargetPolicy::query()->count();

        $this->actingAs($this->platformAdmin, 'admin')->post('/admin/unit-target', [
            'unit_diamonds' => '10000', 'agency_percent' => '20', 'bd_percent' => '10', 'start_mode' => 'now', 'confirm_big_change' => 1,
        ])->assertRedirect(admin_url('agency-target-units'))->assertSessionHasErrors(['form' => __('agency_target_old_unit_screen_gone')]);

        $this->assertSame($before, UnitTargetPolicy::query()->count(), 'no version was written');
    }

    public function test_a_post_to_the_old_switch_switches_nothing_and_writes_nothing(): void
    {
        $policies = UnitTargetPolicy::query()->count();
        $changes = DB::table('unit_target_system_changes')->count();

        $this->actingAs($this->platformAdmin, 'admin')->post('/admin/unit-target/switch', [
            'system' => UnitTargetSystem::UNIT, 'unit_diamonds' => '10000', 'agency_percent' => '20', 'bd_percent' => '10', 'confirm_switch' => '1',
        ])->assertRedirect(admin_url('agency-target-system'))->assertSessionHasErrors(['form' => __('agency_target_old_switch_gone')]);

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current(), 'nothing switched');
        $this->assertSame($policies, UnitTargetPolicy::query()->count(), 'no version was written');
        $this->assertSame($changes, DB::table('unit_target_system_changes')->count(), 'no switch row');
    }

    /** an old server's sidebar rows of the two screens leave (2026_11_18_210000); a row the owner arranged by hand stays */
    public function test_the_old_sidebar_rows_leave_an_old_menu(): void
    {
        $parent = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 90, 'title' => 'QA Old ' . uniqid(), 'icon' => 'fa-bars', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        $unit = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => 1, 'title' => 'Unit Target', 'icon' => 'fa-bars', 'uri' => 'unit-target', 'created_at' => now(), 'updated_at' => now()]);
        $grid = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => 2, 'title' => 'Targets', 'icon' => 'fa-bars', 'uri' => 'targets', 'created_at' => now(), 'updated_at' => now()]);
        $mine = Schema::hasColumn('admin_menu', 'arranged')
            ? (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => 3, 'title' => 'Targets', 'icon' => 'fa-bars', 'uri' => '/targets', 'arranged' => 1, 'created_at' => now(), 'updated_at' => now()])
            : null;
        DB::table('admin_role_menu')->insert(['role_id' => $this->adminRoleId('administrator'), 'menu_id' => $unit, 'created_at' => now(), 'updated_at' => now()]);

        (require base_path('Modules/Targets/Database/Migrations/2026_11_18_210000_the_old_target_screens_leave_the_menu.php'))->up();

        $this->assertSame(0, DB::table('admin_menu')->whereIn('id', [$unit, $grid])->count(), 'the two rows left');
        $this->assertSame(0, DB::table('admin_role_menu')->where('menu_id', $unit)->count(), 'with their role bindings');
        if ($mine !== null) {
            $this->assertSame(1, DB::table('admin_menu')->where('id', $mine)->count(), 'a row the owner arranged stays');
        }

        (require base_path('Modules/Targets/Database/Migrations/2026_11_18_210000_the_old_target_screens_leave_the_menu.php'))->up();
        $this->assertSame(0, DB::table('admin_menu')->whereIn('id', [$unit, $grid])->count(), 'twice is once');
    }
}
