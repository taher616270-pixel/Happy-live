<?php

namespace Modules\AgencyApp\Tests\Feature\Agency;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** Cloud audit 10-11: national-id images behind /admin/recommendation-agencies were open to every panel employee. */
class RecommendationAgenciesIdentityGateTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function employee(array $slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'rid_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'rid', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('rid-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    /** @dataProvider identityRoutes */
    public function test_an_employee_without_the_slug_cannot_reach_the_identity_pages(string $method, string $uri, array $body): void
    {
        // A writer with an UNRELATED write permission: a view-only account is refused every write by the central
        // RBAC guard, which would make the write routes pass without this controller's own gate doing anything.
        // The controller's middleware is the only protection for these routes.
        $employee = $this->employee(['browse-agencies', 'edit-rooms']);

        $this->actingAs($employee, 'admin')->call($method, $uri, $body)->assertStatus(403);
    }

    public static function identityRoutes(): array
    {
        return [
            'show' => ['GET', '/admin/recommendation-agencies/1', []],
            'edit' => ['GET', '/admin/recommendation-agencies/1/edit', []],
            'update' => ['PUT', '/admin/recommendation-agencies/1', ['face_image_nationalId' => 'x']],
            'update (patch)' => ['PATCH', '/admin/recommendation-agencies/1', ['face_image_nationalId' => 'x']],
            'store' => ['POST', '/admin/recommendation-agencies', ['face_image_nationalId' => 'x', 'user_id' => 1]],
            'create' => ['GET', '/admin/recommendation-agencies/create', []],
            'destroy' => ['DELETE', '/admin/recommendation-agencies/1', []],
        ];
    }

    public function test_the_slug_holder_gets_past_the_gate(): void
    {
        $employee = $this->employee(['show-recommendation-agencies']);

        $this->assertNotSame(403, $this->actingAs($employee, 'admin')->get('/admin/recommendation-agencies/1')->getStatusCode());
    }

    public function test_the_migration_plants_the_four_slugs_once_and_the_controller_uses_exactly_those(): void
    {
        if (! Schema::hasTable('permission_types')) {
            $this->markTestSkipped('permission_types missing');
        }
        $slugs = ['show', 'edit', 'create', 'delete'];
        DB::table('admin_permissions')->whereIn('slug', array_map(fn ($a) => "{$a}-recommendation-agencies", $slugs))->delete();

        $migration = require base_path('Modules/AgencyApp/Database/Migrations/2026_10_12_090000_plant_recommendation_agencies_identity_permissions.php');
        $migration->up();
        $migration->up();

        foreach ($slugs as $a) {
            $this->assertSame(1, DB::table('admin_permissions')->where('slug', "{$a}-recommendation-agencies")->count(), $a);
        }
        $source = file_get_contents(base_path('Modules/AgencyApp/Http/Middleware/EnforceRecommendationAgenciesSlug.php'));
        foreach (['show', 'edit', 'create', 'delete'] as $a) {
            $this->assertStringContainsString("'{$a}-recommendation-agencies'", $source);
        }
    }

    /**
     * Each action needs ITS slug: an account holding exactly one of the four (plus an unrelated write permission, so the
     * central view-only guard stays out of the way) passes only the routes that slug maps to.
     *
     * @dataProvider oneSlugAccounts
     */
    public function test_each_slug_opens_only_its_own_routes(string $held, array $opens): void
    {
        $employee = $this->employee(["{$held}-recommendation-agencies", 'edit-rooms']);
        $routes = [
            'show' => ['GET', '/admin/recommendation-agencies/1'],
            'edit' => ['GET', '/admin/recommendation-agencies/1/edit'],
            'update' => ['PUT', '/admin/recommendation-agencies/1'],
            'patch' => ['PATCH', '/admin/recommendation-agencies/1'],
            'create' => ['GET', '/admin/recommendation-agencies/create'],
            'store' => ['POST', '/admin/recommendation-agencies'],
            'destroy' => ['DELETE', '/admin/recommendation-agencies/1'],
        ];

        foreach ($routes as $name => [$method, $uri]) {
            $status = $this->actingAs($employee, 'admin')->call($method, $uri, ['user_id' => 1])->getStatusCode();
            in_array($name, $opens, true)
                ? $this->assertNotSame(403, $status, "{$held} must open {$name}")
                : $this->assertSame(403, $status, "{$held} must NOT open {$name}");
        }
    }

    public static function oneSlugAccounts(): array
    {
        return [
            'show' => ['show', ['show']],
            'edit' => ['edit', ['edit', 'update', 'patch']],
            'create' => ['create', ['create', 'store']],
            'delete' => ['delete', ['destroy']],
        ];
    }

    public function test_the_super_admin_passes_every_gate(): void
    {
        $admin = $this->employee(['*']);

        foreach ([['GET', '/admin/recommendation-agencies/1'], ['GET', '/admin/recommendation-agencies/1/edit']] as [$method, $uri]) {
            $this->assertNotSame(403, $this->actingAs($admin, 'admin')->call($method, $uri)->getStatusCode(), $uri);
        }
    }

    public function test_the_migration_also_plants_the_role_editor_rows_in_permission_types(): void
    {
        $migration = require base_path('Modules/AgencyApp/Database/Migrations/2026_10_12_090000_plant_recommendation_agencies_identity_permissions.php');
        DB::table('admin_permissions')->where('slug', 'like', '%-recommendation-agencies')->delete();
        $migration->up();

        $ids = DB::table('admin_permissions')->where('slug', 'like', '%-recommendation-agencies')->pluck('id');
        $this->assertCount(4, $ids);
        $this->assertSame(4, DB::table('permission_types')->whereIn('permission_id', $ids)->where('type', 'admin')->count());
    }

    /**
     * PermissionTypeSeeder TRUNCATEs permission_types on every deploy and rebuilds it from its own tree, so a migration
     * alone is wiped at the next deploy: the seeder must declare the four slugs too (merge condition, john's file).
     */
    public function test_the_permission_seeder_declares_the_recommendation_agencies_slugs(): void
    {
        // the slugs moved with the screen: the agencies feature declares them in its panel_permissions slot (the seeder no longer lists them)
        $source = file_get_contents(base_path('Modules/AgencyApp/feature.json'));

        foreach (['create', 'edit', 'delete', 'show'] as $verb) {
            $this->assertStringContainsString('"key": "' . $verb . '-recommendation-agencies"', $source);
        }
    }

    /**
     * The gate is a NAMED middleware class, not a closure in the controller's constructor: a closure makes the route table differ at every
     * boot (a Closure per boot cannot be told apart), so no route-table comparison between two boots could ever hold.
     */
    public function test_the_controller_registers_the_gate_as_a_named_middleware_class(): void
    {
        $controller = new \Modules\AgencyApp\Http\Controllers\web\RecommendationAgencyController();
        $registered = array_map(fn ($m) => $m['middleware'], $controller->getMiddleware());

        $this->assertContains(\Modules\AgencyApp\Http\Middleware\EnforceRecommendationAgenciesSlug::class, $registered);
        $this->assertSame([], array_values(array_filter($registered, fn ($m) => ! is_string($m))), 'no closure middleware');
    }
}
