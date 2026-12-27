<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 11-12: the agency has no panel (cleaned, not hidden). The leftovers of the old agency owner's panel under the platform admin's
 * prefix are gone (agencies 1.7.22, B5): admin/ag (the info box of the signed-in account's own agency) and admin/ag/ag-req (the join
 * requests of the agency the signed-in account owns), their controllers, the dead AgencyControllers\UserTargetController, and the
 * permissions only they checked (agent-request, agent-home). The platform admin's own screens of that prefix stay: ag/users (the Hosts
 * menu), ag/host-diamonds, ag/target. ag/charges went with its controller (agencies 1.7.70 deleted AgencyControllers\ChargeController
 * and left the manifest's route to it; the leftovers card 11-18 took the route off: a GET there is 404).
 *
 * The migration's DDL commits: the class remembers the database and puts every table back when it ends.
 */
class AgencyPanelLeftoversGoneTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    private const MIGRATION = 'Modules/AgencyApp/Database/Migrations/2026_11_12_250000_the_agency_panel_leftovers_are_gone.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    private function superAdmin(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-b5-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA B5 SA', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('qa-b5-all-' . uniqid(), ['name' => 'QA B5 ALL']);
        $all = (int) (DB::table('admin_permissions')->where('slug', '*')->value('id') ?? DB::table('admin_permissions')->insertGetId(['name' => 'QA B5 all ' . uniqid(), 'slug' => '*', 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]));
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $all, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::find($id), 'admin');
        Auth::shouldUse('admin');
    }

    /** @return list<string> "METHOD uri" of the admin prefix's ag routes */
    private function agRoutes(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === 'admin/ag' || str_starts_with($route->uri(), 'admin/ag/')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $m) {
                    $out[] = $m . ' ' . $route->uri();
                }
            }
        }
        sort($out);

        return $out;
    }

    public function test_the_agency_panel_leftovers_are_no_route_and_the_admin_screens_of_the_prefix_stay(): void
    {
        $routes = $this->agRoutes();

        $this->assertSame([], array_values(array_filter($routes, fn (string $r) => $r === 'GET admin/ag' || str_contains($r, 'admin/ag/ag-req') || str_contains($r, 'admin/ag/charges'))), 'a leftover of the agency panel is still routed');
        foreach (['GET admin/ag/users', 'POST admin/ag/users', 'GET admin/ag/users/{user}/edit', 'GET admin/ag/host-diamonds', 'GET admin/ag/target'] as $kept) {
            $this->assertContains($kept, $routes, "{$kept} is an admin screen and must stay");
        }

        $this->superAdmin();
        $this->get('/admin/ag')->assertNotFound();
        $this->get('/admin/ag/ag-req')->assertNotFound();
        $this->get('/admin/ag/ag-req/create')->assertNotFound();
        $this->get('/admin/ag/charges')->assertNotFound();
        $this->get('/admin/ag/users')->assertOk();
    }

    public function test_the_classes_are_gone_and_no_permission_of_them_is_declared(): void
    {
        foreach (['HomeController', 'AgencyJoinRequestController', 'UserTargetController'] as $class) {
            $this->assertFileDoesNotExist(base_path("Modules/AgencyApp/Http/Controllers/Admin/AgencyControllers/{$class}.php"));
        }
        // the agencies split, card 2 (11-17): the panel's other UserTargetController had no route and no feature.json entry, only an alias
        $this->assertFileDoesNotExist(base_path('Modules/AgencyApp/Http/Controllers/Admin/UserTargetController.php'));
        $this->assertFalse(class_exists('Modules\\AgencyApp\\Http\\Controllers\\Admin\\UserTargetController'));
        $this->assertArrayNotHasKey('App\\Admin\\Controllers\\UserTargetController', \Modules\AgencyApp\Support\MovedClasses::map());
        $feature = (string) file_get_contents(base_path('Modules/AgencyApp/feature.json'));
        $this->assertStringNotContainsString('agent-request"', $feature);
        $this->assertStringNotContainsString('infoBox', $feature);
        $this->assertStringNotContainsString('/ag-req', $feature);
        $this->assertStringNotContainsString("'agent-request'", (string) file_get_contents(base_path('Modules/AgencyApp/Providers/AgencyAppServiceProvider.php')));
    }

    public function test_the_migration_takes_the_permissions_with_their_grants_and_down_puts_them_back(): void
    {
        foreach (['admin_permissions', 'admin_role_permissions', 'admin_user_permissions', 'admin_role_users'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("`{$t}` missing in the test DB.");
            }
        }
        $migration = require base_path(self::MIGRATION);
        foreach (['admin_permissions', 'admin_role_permissions', 'admin_user_permissions', 'permission_types', 'feature_panel_rows'] as $t) {
            // the test database ran the migration already: its backups are emptied, never dropped (the class puts every table back)
            if (Schema::hasTable($t . '_agency_panel_backup_20261112')) {
                DB::table($t . '_agency_panel_backup_20261112')->delete();
            }
        }
        DB::table('admin_permissions')->whereIn('slug', ['browse-agent-request', 'delete-agent-request', 'browse-agent-home'])->delete();

        $permission = fn (string $slug) => (int) DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        $gone = [$permission('browse-agent-request'), $permission('delete-agent-request'), $permission('browse-agent-home')];
        // look-alikes of other screens that must stay (Youssef's review): a slug is taken by its whole name, never by a prefix or a substring
        $existing = fn (string $slug) => (int) (DB::table('admin_permissions')->where('slug', $slug)->value('id') ?? $permission($slug));
        $kept = [$existing('browse-agent-request-history'), $existing('browse-agent-homes'), $existing('edit-agent-home-x'), $permission('qa-b5-kept-' . uniqid())];
        sort($kept);
        $role = $this->adminRoleId('qa-b5-' . uniqid(), ['name' => 'QA B5']);
        $account = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-b5-h-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA B5 H', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([...$gone, ...$kept] as $p) {
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $p, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $account, 'permission_id' => $p, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => 'agencies', 'kind' => 'permission', 'ref_key' => 'browse-agent-request'], ['ref_id' => $gone[0], 'created_at' => now()]);
        }
        $snapshot = fn () => [
            DB::table('admin_permissions')->whereIn('id', [...$gone, ...$kept])->orderBy('id')->pluck('slug')->all(),
            DB::table('admin_role_permissions')->where('role_id', $role)->orderBy('permission_id')->pluck('permission_id')->all(),
            DB::table('admin_user_permissions')->where('user_id', $account)->orderBy('permission_id')->pluck('permission_id')->all(),
        ];
        $before = $snapshot();
        // the account's cached permission sets, under the four keys the panel reads: up() must forget each (the migration writes the forget out)
        $cacheKeys = fn (int $id): array => ["admin_user_permissions_{$id}_v" . \Illuminate\Support\Facades\Cache::get('admin_perm_cache_version', 1), "user_permissions_{$id}_v" . \Illuminate\Support\Facades\Cache::get('admin_perm_cache_version', 1), "admin_user_permissions_{$id}", "user_permissions_{$id}"];
        foreach ($cacheKeys($account) as $key) {
            \Illuminate\Support\Facades\Cache::put($key, 'stale', 600);
        }

        $migration->up();
        foreach ($cacheKeys($account) as $key) {
            $this->assertFalse(\Illuminate\Support\Facades\Cache::has($key), "up() left the cached set {$key}");
        }
        $migration->up();

        $this->assertSame([DB::table('admin_permissions')->whereIn('id', $kept)->orderBy('id')->pluck('slug')->all(), $kept, $kept], $snapshot(), 'only the leftovers\' permissions and their grants are taken');
        $this->assertSame(4, DB::table('admin_permissions')->whereIn('id', $kept)->count(), 'a look-alike slug was taken');
        if (Schema::hasTable('feature_panel_rows')) {
            $this->assertFalse(DB::table('feature_panel_rows')->where('feature_slug', 'agencies')->where('ref_key', 'browse-agent-request')->exists());
        }
        $this->assertSame(3, DB::table('admin_permissions_agency_panel_backup_20261112')->whereIn('id', $gone)->count(), 'kept once, a second run adds nothing');

        $migration->down();
        $migration->down();

        $this->assertSame($before, $snapshot());
    }

    /** Youssef's review: down() puts a row back only where it still fits - a slug made again keeps its new row, a gone role gets nothing */
    public function test_down_skips_a_slug_made_again_and_gives_grants_back_only_to_roles_that_still_exist(): void
    {
        $migration = require base_path(self::MIGRATION);
        foreach (['admin_permissions', 'admin_role_permissions', 'admin_user_permissions', 'permission_types', 'feature_panel_rows'] as $t) {
            if (Schema::hasTable($t . '_agency_panel_backup_20261112')) {
                DB::table($t . '_agency_panel_backup_20261112')->delete();
            }
        }
        DB::table('admin_permissions')->whereIn('slug', ['browse-agent-request', 'delete-agent-request'])->delete();
        $permission = fn (string $slug) => (int) DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        $browse = $permission('browse-agent-request');
        $delete = $permission('delete-agent-request');
        $staying = $this->adminRoleId('qa-b5-stays-' . uniqid(), ['name' => 'QA B5 STAYS']);
        $leaving = $this->adminRoleId('qa-b5-leaves-' . uniqid(), ['name' => 'QA B5 LEAVES']);
        foreach ([$staying, $leaving] as $role) {
            foreach ([$browse, $delete] as $p) {
                DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $p, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $migration->up();
        // meanwhile: delete-agent-request is made again (another id), and one role is gone
        $remade = $permission('delete-agent-request');
        DB::table('admin_roles')->where('id', $leaving)->delete();

        $migration->down();

        $this->assertSame([$remade], DB::table('admin_permissions')->where('slug', 'delete-agent-request')->pluck('id')->map(fn ($id) => (int) $id)->all(), 'the slug made again lost its row, or the old one came back next to it');
        $this->assertSame([$browse], DB::table('admin_permissions')->where('slug', 'browse-agent-request')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$browse], DB::table('admin_role_permissions')->where('role_id', $staying)->pluck('permission_id')->map(fn ($id) => (int) $id)->all(), 'the grant of the old delete row came back, or browse did not');
        $this->assertSame(0, DB::table('admin_role_permissions')->where('role_id', $leaving)->count(), 'a grant went back to a role that is gone');
    }
}
