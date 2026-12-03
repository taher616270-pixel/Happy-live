<?php

namespace Tests\Feature\Rbac;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * review of cd3018f4.
 *
 * The guard read `_action`/`_model` with input() (body wins over the query
 * string); the vendor executor, RowAction::retrieveModel and
 * BatchAction::retrieveModel read them with get() (query wins over the body).
 * A request carrying an allowed action in the body and Encore's generic Delete
 * on a platform admin in the query passed the guard and deleted the admin.
 *
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s
 * and kills the PHPUnit process.
 */
class HandleParametersHaveOneSourceTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL admin schema, but the test DB is not MySQL.');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_user_permissions', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->fail("required table {$table} is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).");
            }
        }

        Cache::flush();
    }

    private function admin(array $attributes = []): Admin
    {
        $id = DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'i131s_' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'issue 131 split',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));

        return Admin::findOrFail($id);
    }

    private function grant(Admin $admin, string ...$slugs): Admin
    {
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_user_permissions')->insert([
                'user_id' => $admin->id, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Admin::flushAllCachedPermissions();

        return $admin;
    }

    private function platformAdmin(array $attributes = []): Admin
    {
        $admin = $this->admin($attributes);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $admin;
    }

    private function send(Admin $actor, string $url, array $body)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post($url, $body);
    }

    private function adminRowIntact(int $id): bool
    {
        return DB::table('admin_users')->where('id', $id)->whereNull('deleted_at')->exists();
    }

    /** Generic Delete of a platform admin in the query, an action the guard allows in the body. */
    private function splitUrl(string $path, Admin $victim): string
    {
        return $path . '?' . http_build_query([
            '_action' => 'Encore_Admin_Grid_Actions_Delete',
            '_model'  => 'App_Models_Admin',
            '_key'    => $victim->id,
        ]);
    }

    public function test_admin_panel_refuses_a_query_action_behind_an_allowed_body_action(): void
    {
        $victim = $this->platformAdmin();

        // an action some feature registers: a made-up one, so the test does not depend on which features are installed
        \App\Admin\Support\HandleActionRegistry::register('example_feature', ['actions' => ['Example\Admin\Actions\ExampleAction' => ['models' => null, 'permissions' => null]]]);

        $this->send($this->grant($this->admin(), 'edit-example'), $this->splitUrl('/admin/_handle_action_', $victim), [
            '_action' => 'Example_Admin_Actions_ExampleAction',
        ])->assertForbidden();

        $this->assertTrue($this->adminRowIntact($victim->id), 'a platform admin was deleted through the query string');
    }

    public function test_the_body_alone_still_runs_an_allowed_action(): void
    {
        $rowId = (int) DB::table('delete_accounts')->insertGetId(['title' => 'qa reason', 'created_at' => now(), 'updated_at' => now()]);

        $this->send($this->grant($this->admin(), 'delete-delete-account-details'), '/admin/_handle_action_', [
            '_action' => 'Encore_Admin_Grid_Actions_Delete', '_model' => 'App_Models_DeleteAccount', '_key' => $rowId,
        ])->assertOk();

        $this->assertFalse(DB::table('delete_accounts')->where('id', $rowId)->exists());
    }
}
