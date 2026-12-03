<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Modules\PaymentGateways\Support\UserCoinsAudit;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A charge or a deduction of a USER above the shared ceiling (AdminBalanceAdjustment::MAX_COINS) by a staff member who is not the super admin tells the
 * super admin by the panel bell (the twin of the agency rule). The ceiling is the constant: nothing here writes the number.
 */
class BigUserChargeTellsTheSuperAdminTest extends RegressionTestCase
{
    private function plantTheNotification(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true);
        foreach (NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'payment_gateways') as $type) {
            NotificationTemplates::plant($type, 'payment_gateways');
        }
    }

    private function actAs(string $roleSlug): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'bu_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Staff Sam', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId($roleSlug, ['name' => $roleSlug]), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::increment('admin_perm_cache_version');
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);
    }

    private function charge(User $user, string $type, int $amount): void
    {
        $payload = ['userId' => $user->id, 'charge_type' => $type, 'amount' => (string) $amount, 'confirm_amount' => (string) $amount, 'admin_note' => 'QA probe: a reason long enough'];
        $request = Request::create('/x', 'POST', $payload);
        $this->app->instance('request', $request);
        (new UsersChargeAction())->setUserId($user->id)->handle($request);
    }

    private function bells(): int
    {
        return DB::table('admin_notifications')->count();
    }

    public function test_the_rule_asks_the_shared_ceiling_in_both_directions_and_is_quiet_for_the_super_admin(): void
    {
        $ceiling = AdminBalanceAdjustment::MAX_COINS;

        $this->assertFalse(UserCoinsAudit::shouldAlert($ceiling, false), 'the ceiling itself is quiet');
        $this->assertTrue(UserCoinsAudit::shouldAlert($ceiling + 1, false));
        $this->assertTrue(UserCoinsAudit::shouldAlert(-($ceiling + 1), false), 'a deduction above it too');
        $this->assertFalse(UserCoinsAudit::shouldAlert($ceiling * 5, true), 'the super admin pressing it is not told of himself');
        $this->assertFalse(UserCoinsAudit::shouldAlert(50, false));
    }

    public function test_a_staff_charge_above_the_ceiling_rings_the_bell_with_who_whom_and_how_much(): void
    {
        $this->plantTheNotification();
        $this->actAs('plain_staff');
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'coin_balance' => 0, 'name' => 'Big Buyer']);
        $before = $this->bells();

        $this->charge($user, 'increment', AdminBalanceAdjustment::MAX_COINS + 1);

        $this->assertSame(AdminBalanceAdjustment::MAX_COINS + 1, (int) $user->fresh()->coin_balance, 'the charge itself went through');
        $this->assertSame($before + 1, $this->bells(), 'one bell');
        $row = DB::table('admin_notifications')->latest('id')->first();
        $this->assertStringContainsString('Staff Sam', (string) $row->message);
        $this->assertStringContainsString(number_format(AdminBalanceAdjustment::MAX_COINS + 1), (string) $row->message);
    }

    public function test_the_super_admin_and_a_small_charge_ring_nothing(): void
    {
        $this->plantTheNotification();
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'coin_balance' => 0]);

        $this->actAs('administrator');
        $before = $this->bells();
        $this->charge($user, 'increment', AdminBalanceAdjustment::MAX_COINS + 1);
        $this->assertSame($before, $this->bells(), 'the super admin is not told of himself');

        $this->actAs('plain_staff');
        $this->charge($user, 'increment', 500);
        $this->assertSame($before, $this->bells(), 'a small charge is quiet');
    }
}
