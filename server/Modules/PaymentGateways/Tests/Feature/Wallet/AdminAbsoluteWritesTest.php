<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Tests\Feature\Wallet\DiAtomicWritesTest;

use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use App\Models\Admin;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The two admin charge paths, which move the largest single amounts in the
 * product and were the last absolute writers of `users.coin_balance`.
 *
 * Both say the same thing and both said it the same wrong way:
 *
 *     $user->coin_balance += $coins;   // or -= on the decrement side
 *     $user->save();
 *
 * The intent is a DELTA - an admin pressing "add 500 coins" means add, not
 * "declare the balance to be 1500". What the code does is the second one, over
 * a number read earlier in the same request with nothing holding the row, so
 * whatever committed in between is erased. Every other fix in this family
 * erased a credit; these two mostly erase a DEBIT, because the dominant
 * direction here is crediting - which means they do not lose the platform's
 * money, they MINT it, and the charge row and `user_coin_logs` both report
 * success.
 *
 * Measured below, on the original code:
 *
 *   * admin/userscharg crediting 500 while the user spends 200  -> 1500, where
 *     1300 is correct. 200 coins created, and the charge row records a
 *     `balance_before` of 1000 that had already stopped being true.
 *   * UsersChargeAction decrementing 500 from a balance that dropped to 100
 *     during the request -> 500, where the deduction should have been refused.
 *     400 coins created.
 *
 * Neither is an "intentional absolute correction". Nothing on either screen
 * asks for a target balance: chargUsersSleem's form has one field, "coins", and
 * the action's has an amount plus increment/decrement. Absolute corrections
 * live on the Users Setting screen, which carries its own adjustment field
 * (ReportUserController::balanceField) and is not touched here. So the fix is a
 * conditional statement with the arithmetic in MySQL, not an optimistic WHERE
 * and not a refusal on a changed balance.
 *
 * These are support tools used every day on five clients, so every scenario
 * below is paired with the legitimate flow it must not break: the coins land,
 * the charge row is written, the ledger is written, the badge is raised on a
 * credit and not on a debit.
 *
 * The concurrency is real. The competing write runs on a second PDO handle and
 * commits, and it is fired from a `User::retrieved` hook so it lands exactly in
 * the window between the balance this request read and the balance it writes -
 * which is the whole defect. No transaction trait, for the reason
 * DiAtomicWritesTest gives: a wrapped test hides its rows from the other
 * connection.
 */
class AdminAbsoluteWritesTest extends TestCase
{
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin charge paths need the MySQL schema.');
        }

        // Charge levels, invitation commission and the push notification all
        // hang off these writes. None of them touches a balance.
        Queue::fake();
        Cache::flush();

        config(['database.connections.race' => config('database.connections.mysql')]);

        $this->setSetting('withdrawal_rate_user_to_user', '1');
    }

    protected function tearDown(): void
    {
        // The retrieved hook below is registered on the model class, which
        // outlives the test method.
        User::flushEventListeners();
        User::boot();

        DB::setDefaultConnection('mysql');
        DB::purge('race');

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    private function setSetting(string $key, string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget($key);
    }

    private function person(int $coins): User
    {
        $user = User::factory()->create([
            'type_user' => 0,
            'coin_balance'        => $coins,
        ]);

        if ($this->hasGiftBadge()) {
            DB::table('users')->where('id', $user->id)->update(['new_gift' => 0]);
        }

        return $user;
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    /** the badge is the gifts feature's column: a base without it raises none, and the charge must still work */
    private function hasGiftBadge(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('users', 'new_gift');
    }

    private function giftBadge(int $userId): int
    {
        return ! $this->hasGiftBadge() ? 0 : (int) DB::table('users')->where('id', $userId)->value('new_gift');
    }

    /**
     * A gift the user sends the moment the admin request has read their row.
     *
     * Committed on a genuinely separate connection, the same way another
     * PHP-FPM worker would, and gated by `coin_balance >= n` exactly as
     * UpdateUserWhenSendGift::send() gates it - so this helper can never be the
     * thing that creates or destroys coins.
     */
    private function spendWhenTheRequestLoadsTheUser(int $userId, int $amount): void
    {
        $fired = false;

        User::retrieved(function (User $model) use ($userId, $amount, &$fired) {
            if ($fired || (int) $model->id !== $userId) {
                return;
            }

            $fired = true;

            DB::connection('race')
                ->table('users')
                ->where('id', $userId)
                ->where('coin_balance', '>=', $amount)
                ->update(['coin_balance' => DB::raw('coin_balance - ' . $amount)]);
        });
    }

    // ------------------------------------------------------------------
    // Path 1: admin/userscharg  (chargUsersSleemController::store)
    // ------------------------------------------------------------------

    /**
     * The screen gates its own write on can('*'), so the actor needs it or the
     * request 403s and every assertion below would be measuring an abort.
     */
    private function signInAsSuperAdmin(): void
    {
        DB::table('admin_users')->where('id', 1)->delete();

        DB::table('admin_users')->insert([
            'id'         => 1,
            'email'   => 'qa-admincharge-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-AdminCharge',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . uniqid(),
            'slug'        => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at'  => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find(1), 'admin');

        // What AuthenticateWeb does for every admin request: createChargeRecord
        // reads Auth::id() through the bare helper, and charges.charger_id is
        // NOT NULL.
        Auth::shouldUse('admin');
    }

    // The screen of Path 1 (admin/userscharg, chargUsersSleemController) was retired in #1045: zero legitimate use on every client, and
    // its credit path had no ledger line and no ceiling. The same guarantees for the surviving screen are Path 2 below.
    public function test_the_retired_userscharg_screen_is_gone(): void
    {
        $this->signInAsSuperAdmin();

        $this->assertSame(404, $this->post('/admin/userscharg', ['user' => ['id' => 1], 'amount' => 500, '_token' => csrf_token()])->getStatusCode());
    }

    // ------------------------------------------------------------------
    // Path 2: UsersChargeAction  (the grid button, both directions)
    // ------------------------------------------------------------------

    private function charge(int $userId, string $type, $amount)
    {
        return (new UsersChargeAction())->handle(new Request([
            'userId'      => $userId,
            'charge_type' => $type,
            'amount'      => $amount,
            'admin_note' => 'qa note for the charge',
            'user_type'   => 'dash',
        ]));
    }

    /**
     * RED before the fix: 1500. Same shape as the screen above.
     */
    public function test_an_increment_does_not_refund_what_the_user_spent_while_it_ran(): void
    {
        $this->signInAsSuperAdmin();

        $user = $this->person(1000);
        $this->spendWhenTheRequestLoadsTheUser($user->id, 200);

        $this->charge($user->id, 'increment', 500);

        $this->assertSame(1300, $this->balance($user->id), '1500 means 200 coins were minted');
    }

    /**
     * The decrement is the expensive one. Its balance check runs against the
     * model the action loaded, so a balance that fell during the request left
     * it writing an absolute figure that was higher than the truth.
     *
     * RED before the fix: 500 written over a real balance of 100 - 400 coins
     * created by a deduction.
     */
    public function test_a_decrement_is_refused_when_the_balance_fell_during_the_request(): void
    {
        $this->signInAsSuperAdmin();

        $user = $this->person(1000);
        $this->spendWhenTheRequestLoadsTheUser($user->id, 900);

        // #578: the row is now read under lock before the balance is judged, so the
        // fallen balance is seen by the check itself (a refusal toast) instead of by
        // the WHERE clause (a ValidationException). Only the toast is accepted: a
        // check made on the stale model would end in the exception instead.
        $response = $this->charge($user->id, 'decrement', 500);
        $this->assertSame('error', $response->send()->getData(true)['toastr']['type'] ?? null, 'a 500 deduction against a real balance of 100 was accepted');

        $this->assertSame(100, $this->balance($user->id), 'the refused deduction still moved the balance');
        $this->assertSame(0, DB::table('charges')->where('user_id', $user->id)->count(),
            'the refusal left a charge row behind, so the transaction committed instead of rolling back');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count(),
            'the refusal left a ledger row claiming the deduction happened');
    }

    /**
     * Legitimate increment: coins, charge row, ledger row, badge.
     */
    public function test_a_quiet_increment_credits_the_user_and_writes_both_records(): void
    {
        $this->signInAsSuperAdmin();

        $user = $this->person(1000);

        Cache::put("data_user_{$user->id}", 'stale', 600);

        $this->charge($user->id, 'increment', 500);

        $this->assertSame(1500, $this->balance($user->id));
        if ($this->hasGiftBadge()) {
            $this->assertSame(1, $this->giftBadge($user->id));
        }

        $log = DB::table('user_coin_logs')->where('user_id', $user->id)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(500.0, (float) $log->amount);
        $this->assertSame(1000.0, (float) $log->amount_before);

        $charge = DB::table('charges')->where('user_id', $user->id)->latest('id')->first();
        $this->assertSame(500.0, (float) $charge->amount);
        $this->assertSame(1000.0, (float) $charge->balance_before);

        $this->assertFalse(Cache::has("data_user_{$user->id}"));
    }

    /**
     * Legitimate decrement. The badge assertion is the one that matters here:
     * the `updating` hook only raised `new_gift` when coin_balance went UP, so a
     * compensation that raised it unconditionally would light a gift badge for
     * a deduction.
     */
    public function test_a_quiet_decrement_debits_the_user_and_raises_no_gift_badge(): void
    {
        $this->signInAsSuperAdmin();

        $user = $this->person(1000);

        $this->charge($user->id, 'decrement', 400);

        $this->assertSame(600, $this->balance($user->id));
        $this->assertSame(0, $this->giftBadge($user->id), 'a deduction lit the gift badge');

        $log = DB::table('user_coin_logs')->where('user_id', $user->id)->latest('id')->first();
        $this->assertSame(-400.0, (float) $log->amount);
        $this->assertSame(1000.0, (float) $log->amount_before);
    }

    /**
     * The pre-existing fast refusal, unchanged: a deduction larger than the
     * balance the screen shows is answered before anything is written.
     */
    public function test_a_decrement_larger_than_the_visible_balance_is_still_refused_up_front(): void
    {
        $this->signInAsSuperAdmin();

        $user = $this->person(100);

        $this->charge($user->id, 'decrement', 500);

        $this->assertSame(100, $this->balance($user->id));
        $this->assertSame(0, DB::table('charges')->where('user_id', $user->id)->count());
    }

    // ------------------------------------------------------------------
    // meow-live-backend#255
    // ------------------------------------------------------------------

    private function totalChargeCoins(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('total_charge_coins');
    }

    /**
     * RED before the fix: 500. The increment side counted the $500 toward
     * total_charge_coins (games unlock threshold, charge_level), and
     * reversing it with a decrement never subtracted anything - an operator
     * who mistakenly charges $100 and reverses it leaves the user
     * permanently over the games/level threshold that mistaken charge
     * unlocked, even though the wallet balance itself is correctly restored.
     */
    public function test_reversing_a_charge_subtracts_it_back_out_of_the_charge_total(): void
    {
        $this->signInAsSuperAdmin();

        $user = $this->person(1000);
        DB::table('users')->where('id', $user->id)->update(['total_charge_coins' => 0]);

        $this->charge($user->id, 'increment', 500);
        $this->assertSame(500, $this->totalChargeCoins($user->id), 'sanity: the increment must count toward the total first');

        $this->charge($user->id, 'decrement', 500);

        $this->assertSame(
            0,
            $this->totalChargeCoins($user->id),
            'reversing the charge must undo its effect on total_charge_coins, not just the wallet balance'
        );
    }

    /**
     * total_charge_coins must never go negative: a reversal larger than
     * what this counter can account for (e.g. a mixed history, or two
     * reversals of the same charge) floors at 0 instead of going negative
     * and corrupting every later games/level threshold check.
     */
    public function test_reversing_more_than_the_recorded_total_floors_at_zero(): void
    {
        $this->signInAsSuperAdmin();

        $user = $this->person(1000);
        DB::table('users')->where('id', $user->id)->update(['total_charge_coins' => 200]);

        $this->charge($user->id, 'decrement', 500);

        $this->assertSame(0, $this->totalChargeCoins($user->id));
    }
}
