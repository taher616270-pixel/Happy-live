<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The profile's earnings-transfer switch stays with the dollar wallet, so a build without payment_gateways still lets the platform admin
 * stop one user's transfers: charge-switch-users (or the platform admin) flips it, anybody else gets 403.
 */
class EarningsTransferSwitchTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-fady-wd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA fady wd switch',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-fady-wd-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'QA-fady-wd', 'uid' => (string) random_int(10000000, 99999999), 'phone' => '+19990000' . random_int(100, 999),
            'email' => 'wd' . uniqid() . '@example.test', 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_route_is_the_dollar_wallets(): void
    {
        $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName('users.toggle-earnings-transfer');
        $this->assertNotNull($route);
        $this->assertSame(\Modules\Wallet\Admin\Controllers\EarningsTransferSwitchController::class, ltrim($route->getActionName(), '\\'));
    }

    public function test_the_grant_flips_the_switch_and_anybody_else_gets_403(): void
    {
        $id = $this->user();

        $this->actingAs($this->employeeWith(['edit-banner']), 'admin')->post("/admin/users/{$id}/toggle-earnings-transfer")->assertStatus(403);
        $this->assertSame(0, (int) DB::table('users')->where('id', $id)->value('earnings_transfer_enabled'));

        $actor = $this->employeeWith(['charge-switch-users']);
        $this->actingAs($actor, 'admin')->post("/admin/users/{$id}/toggle-earnings-transfer")
            ->assertStatus(200)->assertJson(['status' => true, 'message' => __('Disabled Transfer Earnings!')]);
        $this->assertSame(1, (int) DB::table('users')->where('id', $id)->value('earnings_transfer_enabled'), 'the flag blocks transfers while it is 1');

        $this->actingAs($actor, 'admin')->post("/admin/users/{$id}/toggle-earnings-transfer")
            ->assertStatus(200)->assertJson(['message' => __('Enabled Transfer Earnings!')]);
        $this->assertSame(0, (int) DB::table('users')->where('id', $id)->value('earnings_transfer_enabled'));
    }

    private function stored(int $id): int
    {
        return (int) DB::table('users')->where('id', $id)->value('earnings_transfer_enabled');
    }

    public function test_the_page_can_ask_for_the_blocked_value_and_it_is_written_as_it_is(): void
    {
        $id = $this->user();
        $actor = $this->actingAs($this->employeeWith(['charge-switch-users']), 'admin');

        $actor->post("/admin/users/{$id}/toggle-earnings-transfer", ['blocked' => 1])
            ->assertStatus(200)->assertJson(['message' => __('Disabled Transfer Earnings!')]);
        $this->assertSame(1, $this->stored($id));

        // the same ask again keeps it: an explicit value is never turned over
        $actor->post("/admin/users/{$id}/toggle-earnings-transfer", ['blocked' => 1])
            ->assertStatus(200)->assertJson(['message' => __('Disabled Transfer Earnings!')]);
        $this->assertSame(1, $this->stored($id));

        $actor->post("/admin/users/{$id}/toggle-earnings-transfer", ['blocked' => 0])
            ->assertStatus(200)->assertJson(['message' => __('Enabled Transfer Earnings!')]);
        $this->assertSame(0, $this->stored($id));

        $actor->post("/admin/users/{$id}/toggle-earnings-transfer", ['blocked' => 0])
            ->assertStatus(200)->assertJson(['message' => __('Enabled Transfer Earnings!')]);
        $this->assertSame(0, $this->stored($id), 'asking for 0 on a 0 stays 0');
    }

    public function test_a_blocked_value_that_is_not_0_or_1_is_422_and_nothing_changes(): void
    {
        $id = $this->user();
        $actor = $this->actingAs($this->employeeWith(['charge-switch-users']), 'admin');

        foreach ([2, 'x', '01', 'true', [1], ['a' => '1']] as $bad) {
            $actor->post("/admin/users/{$id}/toggle-earnings-transfer", ['blocked' => $bad])->assertStatus(422);
            $this->assertSame(0, $this->stored($id), 'a refused value writes nothing: ' . json_encode($bad));
        }

        DB::table('users')->where('id', $id)->update(['earnings_transfer_enabled' => 1]);
        $actor->post("/admin/users/{$id}/toggle-earnings-transfer", ['blocked' => 'x'])->assertStatus(422);
        $this->assertSame(1, $this->stored($id));
    }
}
