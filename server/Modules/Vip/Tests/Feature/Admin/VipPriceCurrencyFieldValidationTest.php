<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\VipPrivilege;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * OVipController's `price` field is `$form->currency('price')`, and Encore's
 * Currency inputmask (alias 'currency') defaults to two decimal digits, so
 * the browser always posts "100.00", never "100" - `removeMaskOnSubmit`
 * strips only the currency symbol/grouping, not the decimal places. The
 * field's own validation was `integer`, which is FILTER_VALIDATE_INT and
 * rejects ANY decimal point outright: every save from the VIP panel failed
 * silently behind a 200 {status:false} response (#HIGH-1, 2026-09-29).
 */
class VipPriceCurrencyFieldValidationTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    private int $privilegeId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! \App\Support\FeatureModels::has('ware')) {
            $this->markTestSkipped('needs the store (Mall): saving a level creates its products there');
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB (meow_test_s12)');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->loginAsAdministrator();

        $this->privilegeId = DB::table('vip_privileges')->insertGetId([
            'name' => 'qa-vip-price-priv-' . uniqid(), 'type' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-vip-price-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-VIP-PRICE',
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'level'      => random_int(180, 250), // wares.level is tinyint unsigned (max 255)
            'name'       => 'qa-vip-price-' . uniqid(),
            'expire'     => 30,
            'privilegs'  => [$this->privilegeId],
            'chat_pin_limit' => 0,
        ], $overrides);
    }

    private function postAjax(array $data)
    {
        return $this->post('/admin/ovip', $data, ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** "extra pinned chats" is not required (owner 11-06: a form is refused only for the default-language text): blank means none */
    public function test_a_blank_extra_pinned_chats_field_saves_as_zero(): void
    {
        $data = $this->payload(['price' => '100']);
        $data['chat_pin_limit'] = '';
        $this->postAjax($data)->assertOk()->assertJson(['status' => true]);

        $this->assertSame(0, (int) DB::table('o_vips')->where('level', $data['level'])->value('chat_pin_limit'));
    }

    /**
     * The exact string the currency inputmask actually posts. Must save,
     * not bounce off `integer` validation.
     */
    public function test_a_price_posted_as_a_decimal_string_with_trailing_zeros_is_accepted(): void
    {
        $response = $this->postAjax($this->payload(['price' => '100.00']));

        $response->assertStatus(200);
        $response->assertJson(['status' => true]);
        $this->assertDatabaseHas('o_vips', ['price' => 100]);
    }

    public function test_a_plain_integer_price_is_still_accepted(): void
    {
        $response = $this->postAjax($this->payload(['price' => '100']));

        $response->assertStatus(200);
        $response->assertJson(['status' => true]);
        $this->assertDatabaseHas('o_vips', ['price' => 100]);
    }

    /**
     * o_vips.price is BIGINT and VipService::buyVip() charges it straight
     * against users.coin_balance, an integer diamond balance - a real fraction must
     * still be refused, not silently truncated.
     */
    public function test_a_fractional_price_is_still_rejected(): void
    {
        $payload = $this->payload(['price' => '100.5']);

        $response = $this->postAjax($payload);

        $response->assertStatus(200);
        $response->assertJson(['status' => false]);
        $this->assertDatabaseMissing('o_vips', ['name' => $payload['name']]);
    }
}
