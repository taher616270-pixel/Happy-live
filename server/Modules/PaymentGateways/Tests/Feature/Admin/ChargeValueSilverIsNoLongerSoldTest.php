<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The charge values screen offers the coin only; a silver-coin row left from the past still lists and still saves as it was. */
final class ChargeValueSilverIsNoLongerSoldTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-silver-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function ajax(string $method, string $path, array $data = [])
    {
        return $this->call($method, $path, $data, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);
    }

    public function test_a_new_silver_value_is_refused_and_a_coin_value_is_saved(): void
    {
        $this->ajax('POST', '/admin/charge_values', ['usd' => '3.00', 'value' => '30', 'type' => 1]);
        $this->assertDatabaseMissing('charge_values', ['usd' => 3.00]);

        $this->ajax('POST', '/admin/charge_values', ['usd' => '4.00', 'value' => '40', 'type' => 0])->assertJson(['status' => true]);
        $this->assertDatabaseHas('charge_values', ['usd' => 4.00, 'value' => 40, 'type' => 0]);
    }

    public function test_an_old_silver_row_lists_and_keeps_its_type_when_edited(): void
    {
        $id = DB::table('charge_values')->insertGetId(['usd' => 5, 'value' => 50, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->get('/admin/charge_values')->assertOk();
        $this->get("/admin/charge_values/{$id}/edit")->assertOk();

        $this->ajax('PUT', "/admin/charge_values/{$id}", ['usd' => '5.00', 'value' => '55', 'type' => 1])->assertJson(['status' => true]);
        $this->assertDatabaseHas('charge_values', ['id' => $id, 'value' => 55, 'type' => 1]);
    }

    public function test_a_coin_row_cannot_be_turned_into_silver(): void
    {
        $id = DB::table('charge_values')->insertGetId(['usd' => 6, 'value' => 60, 'type' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->ajax('PUT', "/admin/charge_values/{$id}", ['usd' => '6.00', 'value' => '60', 'type' => 1]);
        $this->assertDatabaseHas('charge_values', ['id' => $id, 'type' => 0]);
    }
}
