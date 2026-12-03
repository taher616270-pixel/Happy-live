<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\Wallet\Entities\Charge;

/**
 * The admin charge (UsersChargeAction) and the send of a charge agent (ChargeRepoService::sendMoney, which spends the agency coins since 2026-11-21) moved users.coin_balance with a raw
 * UPDATE and wrote only the legacy user_coin_logs line, so the coin ledger (f_wallet__coin_ledger) never heard of them.
 * Every movement now yields exactly one ledger line of the user, with the class of its kind, the admin and the reason,
 * and the balance it left; the legacy line is written once, by the wrapper.
 */
class AdminChargeAndSendMoneyWriteTheCoinLedgerTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.ledger_mode' => 'strict']);
        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa_ledger_' . uniqid(), 'password' => bcrypt('qa'), 'name' => 'QA', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::find($id);
    }

    private function press(Admin $admin, User $u, string $type, $amount, array $extra = []): mixed
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);

        $action = new UsersChargeAction();
        $action->setUserId($u->id);

        return $action->handle(new Request(array_merge([
            'userId' => $u->id, 'charge_type' => $type, 'amount' => $amount, 'admin_note' => 'ledger test reason',
        ], $extra)));
    }

    private function user(int $balance = 0): User
    {
        $u = User::factory()->create(['coin_balance' => $balance, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $u->forceFill(['uid' => $u->id])->save();

        return $u;
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    /** @return list<object> the user's legs of the ledger, oldest first */
    private function ledger(User $u): array
    {
        return DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->orderBy('id')->get()->all();
    }

    private function legacyLines(User $u, string $type): int
    {
        return DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', $type)->count();
    }

    public function test_an_admin_increase_is_one_mint_paid_ledger_line_with_the_admin_and_the_reason(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(100);

        $this->press($admin, $u, 'increment', 500);

        $this->assertSame(600, $this->balance($u));
        $lines = $this->ledger($u);
        $this->assertCount(1, $lines, 'one movement, one ledger line of the user');
        $this->assertSame('mint_paid', $lines[0]->class);
        $this->assertSame(500, (int) $lines[0]->amount);
        $this->assertSame(600, (int) $lines[0]->balance_after);
        $this->assertSame((int) $admin->id, (int) $lines[0]->actor_admin_id);
        $this->assertSame('ledger test reason', $lines[0]->reason);
        $this->assertSame(1, $this->legacyLines($u, 'admin_charge'), 'the legacy line is written once, by the wrapper');
        $this->assertSame(1, Charge::where('user_id', $u->id)->count());
    }

    public function test_an_admin_decrease_is_one_burn_adjust_ledger_line_and_never_goes_below_zero(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(300);

        $this->press($admin, $u, 'decrement', 120);

        $this->assertSame(180, $this->balance($u));
        $lines = $this->ledger($u);
        $this->assertCount(1, $lines);
        $this->assertSame('burn_adjust', $lines[0]->class);
        $this->assertSame(-120, (int) $lines[0]->amount);
        $this->assertSame(180, (int) $lines[0]->balance_after);
        $this->assertSame((int) $admin->id, (int) $lines[0]->actor_admin_id);
        $this->assertSame('ledger test reason', $lines[0]->reason);
        $this->assertSame(1, $this->legacyLines($u, 'admin_adjustment'));
        $this->assertSame(0, $this->legacyLines($u, 'admin_charge'), 'a deduction is not a sale: no admin_charge line');

        // 181 > 180: refused, nothing moves, nothing is written
        $r = $this->press($admin, $u, 'decrement', 181);
        $this->assertSame('error', $r->send()->getData(true)['toastr']['type'] ?? null);
        $this->assertSame(180, $this->balance($u));
        $this->assertCount(1, $this->ledger($u));
        $this->assertSame(1, Charge::where('user_id', $u->id)->count());
    }

    public function test_the_same_key_twice_moves_and_writes_once(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(100);

        $this->press($admin, $u, 'increment', 50, ['charge_key' => 'qa-key-inc-1']);
        $this->press($admin, $u, 'increment', 50, ['charge_key' => 'qa-key-inc-1']);
        $this->assertSame(150, $this->balance($u));
        $this->assertCount(1, $this->ledger($u));
        $this->assertSame(1, Charge::where('user_id', $u->id)->count());

        $this->press($admin, $u, 'decrement', 30, ['charge_key' => 'qa-key-dec-1']);
        $this->press($admin, $u, 'decrement', 30, ['charge_key' => 'qa-key-dec-1']);
        $this->assertSame(120, $this->balance($u));
        $this->assertCount(2, $this->ledger($u));
        $this->assertSame(2, Charge::where('user_id', $u->id)->count());
    }

    public function test_a_malformed_key_is_refused_before_anything_moves(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(100);

        $this->press($admin, $u, 'increment', 50, ['charge_key' => 'bad key with spaces']);
        $this->assertSame(100, $this->balance($u));
        $this->assertCount(0, $this->ledger($u));
    }

    /** since 2026-11-21 the send of a charge agent spends the AGENCY's coins (a wallet spends its own balance only): no leg of the owner's own coins */
    public function test_a_send_of_a_charge_agent_writes_the_receiving_line_once_and_none_of_the_owners_own_coins(): void
    {
        $owner = $this->user(0);
        DB::table('users')->where('id', $owner->id)->update(['earnings_transfer_enabled' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $receiver = $this->user(0);
        Auth::login($owner->fresh());

        app(ChargeRepoService::class)->sendMoney($owner->fresh(), (string) $receiver->id, 300);

        $this->assertSame(700, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame(0, $this->balance($owner));
        $this->assertSame(300, $this->balance($receiver));
        $this->assertCount(0, $this->ledger($owner), 'the own coins of the owner are not a leg of it');
        $this->assertSame(0, $this->legacyLines($owner, 'transfer_out'));

        $in = $this->ledger($receiver);
        $this->assertCount(1, $in, 'the receiving leg is one ledger line');
        $this->assertSame(300, (int) $in[0]->amount);
        $this->assertSame(300, (int) $in[0]->balance_after);
        $this->assertSame(1, $this->legacyLines($receiver, 'app_charge'));
    }

    public function test_a_send_over_the_agency_coins_writes_no_ledger_line_whatever_the_owner_holds(): void
    {
        $owner = $this->user(100000);
        DB::table('users')->where('id', $owner->id)->update(['earnings_transfer_enabled' => 0]);
        $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 100, 'country_id' => $this->sharedCountryId()]);
        $receiver = $this->user(0);
        Auth::login($owner->fresh());

        try {
            app(ChargeRepoService::class)->sendMoney($owner->fresh(), (string) $receiver->id, 101);
            $this->fail('a send above the agency coins must be refused');
        } catch (\Throwable $e) {
            $this->assertStringContainsStringIgnoringCase('not enough', $e->getMessage());
        }

        $this->assertSame(100000, $this->balance($owner));
        $this->assertCount(0, $this->ledger($owner));
        $this->assertCount(0, $this->ledger($receiver));
    }
}
