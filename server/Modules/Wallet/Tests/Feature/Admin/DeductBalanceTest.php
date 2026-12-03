<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Wallet\Admin\Controllers\DeductBalanceController;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * "Deduct balance" on the user's profile (the page of the Balance Correction is gone): an administrator only takes. A balance goes DOWN by the amount, never up; anything
 * that is not a positive number is a 422 and changes nothing; the balance cannot be taken below what the user holds; a reason is required; a deleted account is refused.
 */
class DeductBalanceTest extends TestCase
{
    use DatabaseTransactions;

    private const REASON = 'support ticket 4411: duplicated gift';

    private function admin(array $permissions): Admin
    {
        $tag = 'qa-deduct-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId(['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = DB::table('admin_roles')->insertGetId(['name' => $tag, 'slug' => $tag, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($adminId);
    }

    private function user(array $columns = []): int
    {
        return DB::table('users')->insertGetId(array_merge([
            'name' => 'deduct ' . uniqid(), 'uid' => 'DD' . random_int(1000000, 9999999), 'coin_balance' => 1000, 'exchange_diamonds' => 500, 'points' => 50,
            ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now(),
        ], $columns));
    }

    private function deduct(int $userId, array $input, string|array $permissions = ['wallet.deduct-user-balance']): array
    {
        $this->actingAs($this->admin((array) $permissions), 'admin');
        $input += ['key' => (string) \Illuminate\Support\Str::uuid()];
        $request = Request::create('/admin/users/' . $userId . '/deduct-balance', 'POST', $input, [], [], ['HTTP_ACCEPT' => 'application/json']);
        $response = (new DeductBalanceController())($request, $userId);

        return [$response->getStatusCode(), $response->getData(true)];
    }

    private function coins(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    public function test_coins_go_down_by_the_amount_with_a_ledger_line_and_the_reason_on_the_charges_row(): void
    {
        $id = $this->user();
        [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => '300', 'reason' => self::REASON]);

        $this->assertSame(200, $status);
        $this->assertSame(700, $this->coins($id));
        $line = DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('unit', 'coin')->first();
        $this->assertNotNull($line, 'a line of the coin ledger');
        $this->assertSame(-300, (int) $line->amount);
        $this->assertSame('burn_adjust', $line->class);
        $this->assertSame(self::REASON, DB::table('charges')->where('user_id', $id)->where('charger_type', 'adjustment')->value('admin_note'));
    }

    public function test_nothing_that_is_not_a_positive_number_is_taken_and_no_balance_ever_rises(): void
    {
        $id = $this->user();
        foreach (['-5', '0', '', ' ', '1.5', 'abc', '1e3', '+7', '٣', '0.00'] as $bad) {
            [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => $bad, 'reason' => self::REASON]);
            $this->assertSame(422, $status, "'{$bad}' is refused");
            $this->assertSame('deduction_invalid', $body['code']);
        }
        [$status] = $this->deduct($id, ['unit' => 'coins', 'amount' => ['5'], 'reason' => self::REASON]);
        $this->assertSame(422, $status, 'an array is not a number');
        [$status, $body] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '-1', 'reason' => self::REASON]);
        $this->assertSame(422, $status);
        [$status, $body] = $this->deduct($id, ['unit' => 'gems', 'amount' => '5', 'reason' => self::REASON]);
        $this->assertSame('unit_invalid', $body['code'], 'only coins, diamonds, dollars and points');

        $row = DB::table('users')->where('id', $id)->first();
        $this->assertSame([1000, 500, 50], [(int) $row->coin_balance, (int) $row->exchange_diamonds, (int) $row->points], 'not one balance moved, up or down');
    }

    public function test_a_balance_is_never_taken_below_what_the_user_holds_and_a_reason_is_required(): void
    {
        $id = $this->user();
        [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => '1001', 'reason' => self::REASON]);
        $this->assertSame([422, 'insufficient_balance'], [$status, $body['code']]);
        $this->assertSame(1000, $this->coins($id));

        [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => '10', 'reason' => 'short']);
        $this->assertSame([422, 'reason_required'], [$status, $body['code']]);
        $this->assertSame(1000, $this->coins($id));
    }

    public function test_an_amount_above_the_ceiling_must_be_typed_twice(): void
    {
        $id = $this->user(['coin_balance' => 5_000_000_000_000]);
        [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => '2000000000000', 'reason' => self::REASON]);
        $this->assertSame([422, 'confirm_amount_required'], [$status, $body['code']]);
        $this->assertSame(5_000_000_000_000, $this->coins($id));

        [$status] = $this->deduct($id, ['unit' => 'coins', 'amount' => '2000000000000', 'confirm_amount' => '2000000000000', 'reason' => self::REASON]);
        $this->assertSame(200, $status);
        $this->assertSame(3_000_000_000_000, $this->coins($id));
    }

    public function test_the_double_typing_starts_above_one_trillion_and_nothing_passes_nine_quadrillion(): void
    {
        $id = $this->user(['coin_balance' => 9_000_000_000_000_000]);

        // exactly the ceiling: one typing is enough
        [$status] = $this->deduct($id, ['unit' => 'coins', 'amount' => '1000000000000', 'reason' => self::REASON]);
        $this->assertSame(200, $status);
        $this->assertSame(8_999_000_000_000_000, $this->coins($id));

        // one coin above it: the amount must be typed again
        [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => '1000000000001', 'reason' => self::REASON]);
        $this->assertSame([422, 'confirm_amount_required'], [$status, $body['code']]);
        [$status] = $this->deduct($id, ['unit' => 'coins', 'amount' => '1000000000001', 'confirm_amount' => '1000000000001', 'reason' => self::REASON]);
        $this->assertSame(200, $status);
        $this->assertSame(8_997_999_999_999_999, $this->coins($id));

        // past 9e15 nothing passes, typed twice or not
        [$status] = $this->deduct($id, ['unit' => 'coins', 'amount' => '9000000000000001', 'confirm_amount' => '9000000000000001', 'reason' => self::REASON]);
        $this->assertSame(422, $status);
        $this->assertSame(8_997_999_999_999_999, $this->coins($id));
    }

    public function test_past_nine_quadrillion_the_refusal_comes_from_the_ceiling_not_from_the_balance(): void
    {
        // the user holds MORE than the amount, so only the ceiling can refuse it, and the amount is typed twice, so only the ceiling can refuse it
        $id = $this->user(['coin_balance' => 9_500_000_000_000_000, 'exchange_diamonds' => 9_500_000_000_000_000, 'points' => 9_500_000_000_000_000]);
        foreach (['coins', 'diamonds', 'points'] as $unit) {
            [$status, $body] = $this->deduct($id, ['unit' => $unit, 'amount' => '9000000000000001', 'confirm_amount' => '9000000000000001', 'reason' => self::REASON]);
            $this->assertSame([422, 'confirm_amount_required'], [$status, $body['code']], $unit . ': refused by the ceiling');

            [$status] = $this->deduct($id, ['unit' => $unit, 'amount' => '9000000000000000', 'confirm_amount' => '9000000000000000', 'reason' => self::REASON]);
            $this->assertSame(200, $status, $unit . ': exactly 9e15 typed twice goes through');
        }
        $row = DB::table('users')->where('id', $id)->first();
        $this->assertSame([500_000_000_000_000, 500_000_000_000_000, 500_000_000_000_000], [(int) $row->coin_balance, (int) $row->exchange_diamonds, (int) $row->points]);
    }

    public function test_dollars_are_typed_twice_above_ten_thousand_dollars_not_above_the_coin_threshold(): void
    {
        $id = $this->user();
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => 100_000, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        [$status] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '10000', 'reason' => self::REASON]);
        $this->assertSame(200, $status, 'ten thousand dollars asks nothing more');

        [$status, $body] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '10001', 'reason' => self::REASON]);
        $this->assertSame([422, 'confirm_amount_required'], [$status, $body['code']]);

        [$status] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '10001', 'confirm_amount' => '10002', 'reason' => self::REASON]);
        $this->assertSame(422, $status, 'a different amount is not a confirmation');

        [$status] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '10001', 'confirm_amount' => '10001', 'reason' => self::REASON]);
        $this->assertSame(200, $status);
        $this->assertSame(10_000, AdminBalanceAdjustment::USD_CONFIRM_ABOVE);
    }

    public function test_the_dialog_carries_the_two_thresholds_the_server_judges_by(): void
    {
        $id = $this->user();
        $this->actingAs($this->admin(['wallet.deduct-user-balance']), 'admin');
        $html = \Modules\Wallet\Admin\ProfileLogsTab::render(\App\Models\User::findOrFail($id), Request::create('/admin/users/' . $id));

        $this->assertSame(1, preg_match('/data-confirm-above="(\d+)"/', $html, $coins), 'the coin threshold is on the form');
        $this->assertSame(1, preg_match('/data-confirm-above-usd="(\d+)"/', $html, $usd), 'the dollar threshold is on the form');
        $this->assertSame((string) AdminBalanceAdjustment::MAX_COINS, $coins[1]);
        $this->assertSame((string) AdminBalanceAdjustment::USD_CONFIRM_ABOVE, $usd[1]);
    }

    public function test_diamonds_and_points_go_down_and_the_diamonds_have_their_own_ledger_line(): void
    {
        $id = $this->user();
        [$status] = $this->deduct($id, ['unit' => 'diamonds', 'amount' => '200', 'reason' => self::REASON]);
        $this->assertSame(200, $status);
        [$status] = $this->deduct($id, ['unit' => 'points', 'amount' => '20', 'reason' => self::REASON]);
        $this->assertSame(200, $status);

        $row = DB::table('users')->where('id', $id)->first();
        $this->assertSame(300, (int) $row->exchange_diamonds);
        $this->assertSame(30, (int) $row->points);
        $log = DB::table('f_wallet__diamond_logs')->where('user_id', $id)->first();
        $this->assertSame([-200, 500, 'admin_adjustment'], [(int) $log->amount, (int) $log->balance_before, $log->type]);

        [$status, $body] = $this->deduct($id, ['unit' => 'points', 'amount' => '31', 'reason' => self::REASON]);
        $this->assertSame('insufficient_balance', $body['code']);
        $this->assertSame(30, (int) DB::table('users')->where('id', $id)->value('points'));
    }

    public function test_a_diamond_and_a_points_deduction_name_the_administrator_and_the_reason_on_their_own_line(): void
    {
        $id = $this->user();
        $this->deduct($id, ['unit' => 'diamonds', 'amount' => '200', 'reason' => self::REASON]);
        $adminId = (int) \Illuminate\Support\Facades\Auth::guard('admin')->id();
        $this->deduct($id, ['unit' => 'points', 'amount' => '20', 'reason' => self::REASON . ' (points)']);
        $pointsAdmin = (int) \Illuminate\Support\Facades\Auth::guard('admin')->id();

        $diamonds = DB::table('f_wallet__diamond_logs')->where('user_id', $id)->get();
        $this->assertCount(1, $diamonds);
        $this->assertSame([$adminId, self::REASON], [(int) $diamonds[0]->actor_admin_id, $diamonds[0]->reason]);
        $points = DB::table('f_wallet__points_logs')->where('user_id', $id)->get();
        $this->assertCount(1, $points);
        $this->assertSame([-20, 50, $pointsAdmin, self::REASON . ' (points)', 'admin_adjustment'], [(int) $points[0]->amount, (int) $points[0]->balance_before, (int) $points[0]->actor_admin_id, $points[0]->reason, $points[0]->type]);
        $this->assertNotSame(0, $adminId);
    }

    public function test_the_coin_deduction_names_the_administrator_and_the_reason_on_both_legs_of_the_ledger(): void
    {
        $id = $this->user();
        $this->deduct($id, ['unit' => 'coins', 'amount' => '300', 'reason' => self::REASON]);
        $adminId = (int) \Illuminate\Support\Facades\Auth::guard('admin')->id();

        $legs = DB::table(CoinLedger::TABLE)->where('txn_id', DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('unit', 'coin')->value('txn_id'))->get();
        $this->assertCount(2, $legs);
        foreach ($legs as $leg) {
            $this->assertSame([$adminId, self::REASON], [(int) $leg->actor_admin_id, $leg->reason]);
        }
    }

    public function test_the_diamond_and_points_balances_are_never_taken_below_zero_and_the_whole_balance_can_be_taken(): void
    {
        $id = $this->user();
        [$status, $body] = $this->deduct($id, ['unit' => 'diamonds', 'amount' => '501', 'reason' => self::REASON]);
        $this->assertSame([422, 'insufficient_balance'], [$status, $body['code']]);
        $this->assertSame(500, (int) DB::table('users')->where('id', $id)->value('exchange_diamonds'), 'a balance of 500 did not go to -1');
        $this->assertSame(0, DB::table('f_wallet__diamond_logs')->where('user_id', $id)->count(), 'a refused deduction leaves no line');

        [$status] = $this->deduct($id, ['unit' => 'diamonds', 'amount' => '500', 'reason' => self::REASON]);
        $this->assertSame(200, $status, 'exactly what the user holds can be taken');
        $this->assertSame(0, (int) DB::table('users')->where('id', $id)->value('exchange_diamonds'));

        [$status] = $this->deduct($id, ['unit' => 'points', 'amount' => '51', 'reason' => self::REASON]);
        $this->assertSame(422, $status);
        $this->assertSame(0, DB::table('f_wallet__points_logs')->where('user_id', $id)->count());
        [$status] = $this->deduct($id, ['unit' => 'points', 'amount' => '50', 'reason' => self::REASON]);
        $this->assertSame(200, $status);
        $this->assertSame(0, (int) DB::table('users')->where('id', $id)->value('points'));
    }

    public function test_the_profile_forgets_its_cached_data_after_a_deduction_and_only_after_one_that_happened(): void
    {
        $id = $this->user();
        $cache = fn (): mixed => \Illuminate\Support\Facades\Cache::get("data_user_{$id}");

        \Illuminate\Support\Facades\Cache::put("data_user_{$id}", ['stale' => true], 600);
        $this->deduct($id, ['unit' => 'coins', 'amount' => '5000', 'reason' => self::REASON]);
        $this->assertSame(['stale' => true], $cache(), 'a refused deduction (more than the balance) changes nothing, the cache stays');

        foreach (['coins', 'diamonds', 'dollars', 'points'] as $unit) {
            if ($unit === 'dollars') {
                DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
            \Illuminate\Support\Facades\Cache::put("data_user_{$id}", ['stale' => true], 600);
            [$status] = $this->deduct($id, ['unit' => $unit, 'amount' => '5', 'reason' => self::REASON]);
            $this->assertSame(200, $status, $unit);
            $this->assertNull($cache(), "the cached profile data is forgotten after a {$unit} deduction");
        }
    }

    // ---- one press is one deduction

    private function pressTwice(int $id, string $unit, string $amount): array
    {
        $key = (string) \Illuminate\Support\Str::uuid();

        return [$this->deduct($id, ['unit' => $unit, 'amount' => $amount, 'reason' => self::REASON, 'key' => $key]), $this->deduct($id, ['unit' => $unit, 'amount' => $amount, 'reason' => self::REASON, 'key' => $key])];
    }

    public function test_two_presses_of_the_same_opening_take_the_coins_once_and_the_second_answers_replayed(): void
    {
        $id = $this->user(['coin_balance' => 300]);
        [[$s1, $b1], [$s2, $b2]] = $this->pressTwice($id, 'coins', '300');

        $this->assertSame(200, $s1);
        $this->assertArrayNotHasKey('replayed', $b1);
        $this->assertSame([200, true], [$s2, $b2['replayed'] ?? false], 'the second press is a replay, not "more than the user holds" (the balance is zero by now)');
        $this->assertSame(0, $this->coins($id));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $id)->where('type', 'admin_adjustment')->count());
        $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('unit', 'coin')->count(), 'one ledger line of the user, one transaction');
        $this->assertSame(1, DB::table('charges')->where('user_id', $id)->where('charger_type', 'adjustment')->count());
    }

    public function test_two_presses_take_the_diamonds_the_points_and_the_dollars_once_each(): void
    {
        $id = $this->user();
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        [, [$s, $b]] = $this->pressTwice($id, 'diamonds', '200');
        $this->assertSame([200, true], [$s, $b['replayed'] ?? false]);
        $this->assertSame(300, (int) DB::table('users')->where('id', $id)->value('exchange_diamonds'));
        $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $id)->count());

        [, [$s, $b]] = $this->pressTwice($id, 'points', '20');
        $this->assertSame([200, true], [$s, $b['replayed'] ?? false]);
        $this->assertSame(30, (int) DB::table('users')->where('id', $id)->value('points'));
        $this->assertSame(1, DB::table('f_wallet__points_logs')->where('user_id', $id)->count());

        [, [$s, $b]] = $this->pressTwice($id, 'dollars', '30.50');
        $this->assertSame([200, true], [$s, $b['replayed'] ?? false]);
        $this->assertSame(30.5, (float) DB::table('users_wallets')->where('user_id', $id)->value('cut_amount'), 'taken once');
        $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('unit', 'usd')->count());
    }

    public function test_the_same_key_on_two_users_deducts_both_and_the_second_is_not_a_replay(): void
    {
        $key = (string) \Illuminate\Support\Str::uuid();
        foreach (['coins', 'diamonds', 'points'] as $unit) {
            $a = $this->user();
            $b = $this->user();
            [$sa, $ba] = $this->deduct($a, ['unit' => $unit, 'amount' => '10', 'reason' => self::REASON, 'key' => $key]);
            [$sb, $bb] = $this->deduct($b, ['unit' => $unit, 'amount' => '10', 'reason' => self::REASON, 'key' => $key]);

            $this->assertSame([200, 200], [$sa, $sb], $unit);
            $this->assertArrayNotHasKey('replayed', $bb, "{$unit}: another user's key is not a repeat");
            $column = ['coins' => 'coin_balance', 'diamonds' => 'exchange_diamonds', 'points' => 'points'][$unit];
            $this->assertSame(
                [DB::table('users')->where('id', $a)->value($column), DB::table('users')->where('id', $b)->value($column)],
                [DB::table('users')->where('id', $a)->value($column), DB::table('users')->where('id', $a)->value($column)],
                $unit . ': both users hold the same reduced balance'
            );
            $this->assertSame(['coin_balance' => 990, 'exchange_diamonds' => 490, 'points' => 40][$column], (int) DB::table('users')->where('id', $b)->value($column), "{$unit}: the second user was deducted");
        }
    }

    public function test_a_new_opening_is_a_new_deduction_and_the_same_key_with_another_amount_is_refused(): void
    {
        $id = $this->user();
        $this->deduct($id, ['unit' => 'coins', 'amount' => '100', 'reason' => self::REASON]);
        $this->deduct($id, ['unit' => 'coins', 'amount' => '100', 'reason' => self::REASON]);
        $this->assertSame(800, $this->coins($id), 'two openings: two deductions of the same amount');

        $key = (string) \Illuminate\Support\Str::uuid();
        $this->deduct($id, ['unit' => 'coins', 'amount' => '100', 'reason' => self::REASON, 'key' => $key]);
        [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => '250', 'reason' => self::REASON, 'key' => $key]);
        $this->assertSame([422, 'key_conflict'], [$status, $body['code']]);
        $this->assertSame(700, $this->coins($id));

        // the same key on another balance is another deduction (the key carries the unit)
        [$status] = $this->deduct($id, ['unit' => 'points', 'amount' => '10', 'reason' => self::REASON, 'key' => $key]);
        $this->assertSame(200, $status);
        $this->assertSame(40, (int) DB::table('users')->where('id', $id)->value('points'));

        // the coins and the dollars share the coin ledger and its unique key: the same key on both must not collide
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        [$status] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '5', 'reason' => self::REASON, 'key' => $key]);
        $this->assertSame(200, $status, 'the same key on the dollars after the coins is a deduction of its own');
        $this->assertSame(5.0, (float) DB::table('users_wallets')->where('user_id', $id)->value('cut_amount'));
    }

    public function test_a_deduction_is_taken_off_the_live_balance_not_off_the_figure_the_dialog_showed(): void
    {
        $id = $this->user(['coin_balance' => 1000, 'exchange_diamonds' => 1000]);
        // the dialog showed 1000 of each; a redemption took 400 of each while it was open
        DB::table('users')->where('id', $id)->update(['coin_balance' => 600, 'exchange_diamonds' => 600]);

        $this->deduct($id, ['unit' => 'coins', 'amount' => '300', 'reason' => self::REASON]);
        $this->deduct($id, ['unit' => 'diamonds', 'amount' => '300', 'reason' => self::REASON]);

        $row = DB::table('users')->where('id', $id)->first();
        $this->assertSame([300, 300], [(int) $row->coin_balance, (int) $row->exchange_diamonds], 'never the stale 1000 less 300');
        $this->assertSame(600, (int) DB::table('f_wallet__diamond_logs')->where('user_id', $id)->value('balance_before'), 'the line records the balance it really took from');
        $this->assertSame(600.0, (float) DB::table('user_coin_logs')->where('user_id', $id)->where('type', 'admin_adjustment')->value('amount_before'));
    }

    public function test_a_post_without_a_valid_key_takes_nothing(): void
    {
        $id = $this->user();
        foreach ([null, '', 'not-a-uuid', ['x'], 12345] as $bad) {
            $this->actingAs($this->admin(['wallet.deduct-user-balance']), 'admin');
            $input = ['unit' => 'coins', 'amount' => '10', 'reason' => self::REASON, 'key' => $bad];
            $response = (new DeductBalanceController())(Request::create('/admin/users/' . $id . '/deduct-balance', 'POST', $input, [], [], ['HTTP_ACCEPT' => 'application/json']), $id);
            $this->assertSame(422, $response->getStatusCode(), var_export($bad, true));
            $this->assertSame('key_required', $response->getData(true)['code']);
        }
        $this->assertSame(1000, $this->coins($id));
    }

    public function test_dollars_come_off_what_is_spendable_with_a_usd_line_in_the_ledger(): void
    {
        $id = $this->user();
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => 100, 'cut_amount' => 10, 'pending_amount' => 20, 'created_at' => now(), 'updated_at' => now()]);

        // 100 - 10 paid - 20 held = 70 can be taken
        [$status, $body] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '70.01', 'reason' => self::REASON]);
        $this->assertSame([422, 'insufficient_balance'], [$status, $body['code']]);

        [$status] = $this->deduct($id, ['unit' => 'dollars', 'amount' => '30.50', 'reason' => self::REASON]);
        $this->assertSame(200, $status);
        $wallet = DB::table('users_wallets')->where('user_id', $id)->first();
        $this->assertSame(40.5, (float) $wallet->cut_amount, 'the pot (balance - cut) went from 90 to 59.5');
        $this->assertSame(100.0, (float) $wallet->balance);
        $leg = DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('unit', 'usd')->first();
        $this->assertSame([-305000, 'burn_adjust'], [(int) $leg->amount, $leg->class]);
        $this->assertSame(305000, (int) DB::table(CoinLedger::TABLE)->where('txn_id', $leg->txn_id)->where('leg_no', 2)->value('amount'), 'the other leg sums the unit to zero');
    }

    public function test_only_an_administrator_with_the_permission_and_never_a_deleted_account(): void
    {
        $id = $this->user();
        try {
            $this->deduct($id, ['unit' => 'coins', 'amount' => '5', 'reason' => self::REASON], ['browse-users']);
            $this->fail('an administrator without the permission was let in');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(1000, $this->coins($id));

        DB::table('users')->where('id', $id)->update(['deleted_at' => now()]);
        [$status, $body] = $this->deduct($id, ['unit' => 'coins', 'amount' => '5', 'reason' => self::REASON]);
        $this->assertSame([422, 'account_deleted'], [$status, $body['code']]);
        $this->assertSame(1000, $this->coins($id));
    }

    public function test_the_balance_correction_page_is_gone_from_every_route(): void
    {
        $uris = array_map(fn ($r) => $r->uri(), iterator_to_array(Route::getRoutes()));
        foreach ($uris as $uri) {
            $this->assertFalse(str_starts_with($uri, 'admin/users-settings'), 'the page that raised balances has no route');
            $this->assertFalse(str_starts_with($uri, 'admin/core-wallets') || str_starts_with($uri, 'admin/core-wallet-transactions') || str_starts_with($uri, 'admin/user-wallets'), $uri);
        }
        $this->assertContains('admin/users/{id}/deduct-balance', $uris);
    }

    public function test_the_dialog_on_the_profile_has_a_required_reason_a_disabled_submit_the_same_danger_buttons_and_the_current_balance(): void
    {
        $id = $this->user(['coin_balance' => 4321]);
        $this->actingAs($this->admin(['wallet.deduct-user-balance']), 'admin');
        $html = \Modules\Wallet\Admin\ProfileLogsTab::render(\App\Models\User::findOrFail($id), Request::create('/admin/users/' . $id));

        $this->assertSame(2, substr_count($html, 'pnl-btn pnl-btn--danger'), 'the button of the profile and the one of the dialog are the same kit button');
        $this->assertMatchesRegularExpression('/id="deduct-submit"[^>]*disabled|disabled[^>]*id="deduct-submit"/', $html, 'the submit waits for the amount and the reason');
        $this->assertStringContainsString('class="req"', $html, 'the required mark');
        $this->assertStringContainsString('data-balances="{&quot;coins&quot;:4321', $html, 'the dialog knows the current balance to show current and after');
        $this->assertStringNotContainsString('style=', $html, 'no inline style: the look is the kit\'s');

        $this->actingAs($this->admin(['browse-users']), 'admin');
        $plain = \Modules\Wallet\Admin\ProfileLogsTab::render(\App\Models\User::findOrFail($id), Request::create('/admin/users/' . $id));
        $this->assertStringNotContainsString('deduct-balance', $plain, 'no button without the permission');
    }

    /** runs the dialog's own handler (the oninput written into the confirm field) on a fake form and says whether the submit ends up disabled */
    private function dialogState(string $handler, array $values, int $coins): array
    {
        $script = 'var mk=function(){return {hidden:false,disabled:false,textContent:"",className:"",parentNode:null,classList:{toggle:function(){},add:function(){}}}};'
            . 'var ids={};global.document={getElementById:function(i){if(!ids[i]){ids[i]=mk();ids[i].parentNode={parentNode:mk(),classList:{toggle:function(){}}}}return ids[i]}};'
            . 'var f={dataset:{balances:JSON.stringify({coins:' . $coins . ',diamonds:0,dollars:0,points:0}),confirmAbove:"' . \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::MAX_COINS . '",ucoins:"c",errOver:"o",errNumber:"n"},elements:{unit:{value:"coins"},amount:{value:' . json_encode($values['amount']) . '},reason:{value:' . json_encode($values['reason']) . '},confirm_amount:{value:' . json_encode($values['confirm']) . '}}};'
            . 'var run=function(){' . $handler . '};run.call({form:f});console.log((document.getElementById("deduct-submit").disabled?"disabled":"enabled")+(document.getElementById("deduct-confirm-err").hidden?"":" mismatch")+" "+document.getElementById("deduct-confirm-amount").textContent);';
        $file = tempnam(sys_get_temp_dir(), 'deduct') . '.js';
        file_put_contents($file, $script);
        $out = trim((string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1'));
        @unlink($file);
        $this->assertMatchesRegularExpression('/^(disabled|enabled)( mismatch)? ?[0-9,]*$/', $out, 'the handler ran: ' . $out);

        return ['disabled' => str_starts_with($out, 'disabled'), 'mismatch' => str_contains($out, 'mismatch'), 'amount' => trim((string) preg_replace('/^(disabled|enabled)( mismatch)?/', '', $out))];
    }

    private function submitDisabled(string $handler, array $values, int $coins): bool
    {
        return $this->dialogState($handler, $values, $coins)['disabled'];
    }

    public function test_above_the_ceiling_the_submit_stays_disabled_until_the_amount_is_typed_again_exactly(): void
    {
        if (! str_starts_with(trim((string) shell_exec('node --version 2>&1')), 'v')) {
            $this->markTestSkipped('node is not installed');
        }
        $id = $this->user(['coin_balance' => 4321]);
        $this->actingAs($this->admin(['wallet.deduct-user-balance']), 'admin');
        $html = \Modules\Wallet\Admin\ProfileLogsTab::render(\App\Models\User::findOrFail($id), Request::create('/admin/users/' . $id));
        $this->assertSame(1, preg_match('/name="confirm_amount"[^>]*oninput="([^"]+)"/', $html, $m), 'the confirm field runs the same handler');
        $handler = html_entity_decode($m[1], ENT_QUOTES);
        $reason = 'support ticket 4411: duplicated gift';

        $this->assertFalse($this->submitDisabled($handler, ['amount' => '1000', 'reason' => $reason, 'confirm' => ''], 4321), 'a small amount needs no second typing');
        $this->assertFalse($this->submitDisabled($handler, ['amount' => '2000000000', 'reason' => $reason, 'confirm' => ''], 3000000000), 'two billion is under the ceiling now: no second typing');
        $this->assertTrue($this->submitDisabled($handler, ['amount' => '2000000000000', 'reason' => $reason, 'confirm' => ''], 3000000000000), 'nothing typed again: disabled');
        $this->assertTrue($this->submitDisabled($handler, ['amount' => '2000000000000', 'reason' => $reason, 'confirm' => '200000000000'], 3000000000000), 'a different amount: disabled');
        $this->assertFalse($this->submitDisabled($handler, ['amount' => '2000000000000', 'reason' => $reason, 'confirm' => '2000000000000'], 3000000000000), 'the same amount: enabled');
        $this->assertTrue($this->submitDisabled($handler, ['amount' => '2000000000000', 'reason' => 'short', 'confirm' => '2000000000000'], 3000000000000), 'the reason is still needed');

        $none = $this->dialogState($handler, ['amount' => '2000000000000', 'reason' => $reason, 'confirm' => ''], 3000000000000);
        $wrong = $this->dialogState($handler, ['amount' => '2000000000000', 'reason' => $reason, 'confirm' => '200000000000'], 3000000000000);
        $same = $this->dialogState($handler, ['amount' => '2000000000000', 'reason' => $reason, 'confirm' => '2000000000000'], 3000000000000);
        $this->assertFalse($none['mismatch'], 'an empty field has no error yet');
        $this->assertTrue($wrong['mismatch'], 'a different amount shows the small error under the field');
        $this->assertFalse($same['mismatch']);
        $this->assertSame('2,000,000,000,000', $wrong['amount'], 'the amount to confirm is written with thousands separators');
        $this->assertSame('', $this->dialogState($handler, ['amount' => '1000', 'reason' => $reason, 'confirm' => ''], 4321)['amount'], 'a small amount shows nothing');
    }
}
