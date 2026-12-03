<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * meow-live-backend#394: a stage-12 DOUBLE -> BIGINT column with no
 * ->rules('integer') on its admin form lets an admin type a fraction, which
 * the column itself then silently rounds/truncates instead of refusing -
 * exactly what happened to ExchangeController::form()'s `value` field
 * (exchanges.value) and, on the same review pass, three sibling forms that
 * write a column converted in the same stage: ChargeValueController
 * (charge_values.value),  * CpRelationController (cp_relations.price).
 *
 * Same proof shape as VipPriceCurrencyFieldValidationTest: a real HTTP POST
 * through the actual admin form, not a unit test of the rule string.
 */
class MoneyStageBigintFormValidationTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->loginAsAdministrator();
    }

    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-394-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-394',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function postAjax(string $path, array $data)
    {
        return $this->post($path, $data, ['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function test_exchange_value_rejects_a_fraction_and_accepts_an_integer(): void
    {
        $this->needs([], ['admin/exchanges']);
        $rejected = $this->postAjax('/admin/exchanges', ['diamonds' => 100, 'value' => '10.5', 'type' => 0]);
        $rejected->assertStatus(200);
        $rejected->assertJson(['status' => false]);
        $this->assertDatabaseMissing('exchanges', ['diamonds' => 100]);

        $accepted = $this->postAjax('/admin/exchanges', ['diamonds' => 100, 'value' => '10', 'type' => 0]);
        $accepted->assertStatus(200);
        $accepted->assertJson(['status' => true]);
        $this->assertDatabaseHas('exchanges', ['diamonds' => 100, 'value' => 10]);
    }

    public function test_charge_value_value_rejects_a_fraction_and_accepts_an_integer(): void
    {
        $this->needs([], ['admin/charge_values']);
        $rejected = $this->postAjax('/admin/charge_values', ['usd' => '1.00', 'value' => '10.5', 'type' => 0]);
        $rejected->assertStatus(200);
        $rejected->assertJson(['status' => false]);
        $this->assertDatabaseMissing('charge_values', ['usd' => 1.00]);

        $accepted = $this->postAjax('/admin/charge_values', ['usd' => '1.00', 'value' => '10', 'type' => 0]);
        $accepted->assertStatus(200);
        $accepted->assertJson(['status' => true]);
        $this->assertDatabaseHas('charge_values', ['value' => 10]);
    }

    public function test_cp_relation_price_rejects_a_fraction_and_accepts_an_integer(): void
    {
        $this->needs([], ['admin/cp-relations']);
        $base = [
            'title' => 'qa-394-' . uniqid(),
            'type' => 'friend',
            'relations_number' => 5,
        ];

        $rejected = $this->postAjax('/admin/cp-relations', $base + ['price' => '100.5']);
        $rejected->assertStatus(200);
        $rejected->assertJson(['status' => false]);
        $this->assertDatabaseMissing('cp_relations', ['title' => $base['title']]);

        $accepted = $this->postAjax('/admin/cp-relations', $base + ['price' => '100']);
        $accepted->assertStatus(200);
        $accepted->assertJson(['status' => true]);
        $this->assertDatabaseHas('cp_relations', ['title' => $base['title'], 'price' => 100]);
    }
}
