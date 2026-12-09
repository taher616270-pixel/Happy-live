<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Actions\EarningsAction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #603 (review of EarningsAction): who is paid, which rows move, and what is said when the ledgers disagree.
 * Real MySQL tables; every case builds the shape that used to go wrong.
 */
class EarningsActionInputAndLedgerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['users_wallets', 'user_target_earnings', 'earning_payout_transactions'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        app()->setLocale('en');
    }

    private function user(float $balance = 0, float $cut = 0): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        DB::table('users_wallets')->insert(['user_id' => $u->id, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    }

    private function row(User $u, string $cut, int $year, int $month, $createdAt = null): int
    {
        return DB::table('user_target_earnings')->insertGetId([
            'user_id' => $u->id, 'hours' => '0 / 0', 'days' => '0 / 0', 'earning_usd' => 0, 'agency_earning_usd' => 0,
            'cut_amount' => $cut, 'month' => $month, 'year' => $year, 'is_paid' => 0,
            'created_at' => $createdAt ?? now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{type: ?string, content: string} */
    private function act(array $input): array
    {
        $request = Request::create('/', 'POST', $input);
        app()->instance('request', $request);
        $body = json_decode((new EarningsAction())->handle($request)->send()->getContent(), true);

        return ['type' => $body['toastr']['type'] ?? null, 'content' => (string) ($body['toastr']['content'] ?? '')];
    }

    private function moved(User $u): int
    {
        return DB::table('earning_payout_transactions')->where('type', 0)->where('oid', $u->id)->count();
    }

    // ---- T-1: the id is a strict positive integer -------------------------------------------------------------

    public function test_an_id_with_trailing_junk_pays_nobody(): void
    {
        $victim = $this->user(100);

        foreach ([$victim->id . 'abc', $victim->id . ' ', ' ' . $victim->id, $victim->id . '.9', '0' . $victim->id, '-' . $victim->id, $victim->id . "\n", [$victim->id], '1e3'] as $junk) {
            $r = $this->act(['id' => $junk, 'type' => 'user', 'amount' => '10', 'select_type' => 'decrement']);
            $this->assertSame('error', $r['type'], json_encode($junk));
        }

        $this->assertSame(0, $this->moved($victim));
        $this->assertEquals(0, DB::table('users_wallets')->where('user_id', $victim->id)->value('cut_amount'));
    }

    public function test_the_clean_id_still_pays(): void
    {
        $u = $this->user(100);

        $r = $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '10', 'select_type' => 'decrement']);

        $this->assertSame('success', $r['type']);
        $this->assertSame(1, $this->moved($u));
    }

    public function test_an_agency_id_with_trailing_junk_is_refused_too(): void
    {
        $agencyId = DB::table('agencies')->insertGetId(['name' => 'QA-603-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $r = $this->act(['id' => $agencyId . 'x', 'type' => 'agency', 'amount' => '5', 'select_type' => 'decrement']);

        $this->assertSame('error', $r['type']);
        $this->assertSame(0, DB::table('earning_payout_transactions')->where('type', 1)->where('oid', $agencyId)->count());
    }

    // ---- T-7: type is user or agency, nothing else -------------------------------------------------------------

    public function test_an_unknown_or_non_string_type_is_refused_outright(): void
    {
        $u = $this->user(100);

        foreach (['admin', 'users', 'USER', '', 0, true, ['user']] as $type) {
            $r = $this->act(['id' => (string) $u->id, 'type' => $type, 'amount' => '10', 'select_type' => 'decrement']);
            $this->assertSame('error', $r['type'], json_encode($type));
        }

        $this->assertSame(0, $this->moved($u));
    }

    // ---- T-2: rows hold 4 places, the wallet 2 ----------------------------------------------------------------

    public function test_a_give_back_can_never_drive_a_four_place_row_negative(): void
    {
        $u = $this->user(0, 5.01);
        $rowId = $this->row($u, '5.0051', 2026, 5);
        Log::spy();

        $r = $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '5.01', 'select_type' => 'increment']);

        $this->assertSame('error', $r['type']);
        $this->assertEquals('5.0051', DB::table('user_target_earnings')->where('id', $rowId)->value('cut_amount'), 'the row is untouched');
        $this->assertEquals(5.01, DB::table('users_wallets')->where('user_id', $u->id)->value('cut_amount'), 'and so is the wallet');
        $this->assertSame(0, $this->moved($u), 'and nothing is logged');
        Log::shouldHaveReceived('warning')->withArgs(fn ($m) => str_contains($m, 'cannot absorb'))->once();
    }

    public function test_rows_that_hold_exactly_enough_at_four_places_are_emptied_exactly(): void
    {
        $u = $this->user(0, 5.01);
        $rowId = $this->row($u, '5.0100', 2026, 5);

        $r = $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '5.01', 'select_type' => 'increment']);

        $this->assertSame('success', $r['type']);
        $this->assertEquals('0.0000', DB::table('user_target_earnings')->where('id', $rowId)->value('cut_amount'));
        $this->assertEquals(0, DB::table('users_wallets')->where('user_id', $u->id)->value('cut_amount'));
    }

    // ---- T-3: newest = year, month, id -------------------------------------------------------------------------

    public function test_a_give_back_takes_from_the_newest_month_not_the_newest_created_row(): void
    {
        $u = $this->user(0, 8);
        $may = $this->row($u, '5.0000', 2026, 5, now()->subDays(30));   // newest month, created EARLIER
        $jan = $this->row($u, '3.0000', 2026, 1, now());                // oldest month, created LATER (a backfill)

        $r = $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '4', 'select_type' => 'increment']);

        $this->assertSame('success', $r['type']);
        $this->assertEquals('1.0000', DB::table('user_target_earnings')->where('id', $may)->value('cut_amount'), 'May, the newest month, is lowered first');
        $this->assertEquals('3.0000', DB::table('user_target_earnings')->where('id', $jan)->value('cut_amount'), 'January is untouched');
    }

    public function test_within_one_month_the_highest_id_goes_first_and_the_remainder_spills_to_the_next(): void
    {
        $u = $this->user(0, 6);
        $a = $this->row($u, '3.0000', 2026, 5);
        $b = $this->row($u, '3.0000', 2026, 5);

        $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '4', 'select_type' => 'increment']);

        $this->assertEquals('0.0000', DB::table('user_target_earnings')->where('id', $b)->value('cut_amount'));
        $this->assertEquals('2.0000', DB::table('user_target_earnings')->where('id', $a)->value('cut_amount'));
    }

    // ---- T-4: ledgers that disagree get their own message and a warning -------------------------------------

    public function test_rows_that_hold_less_than_the_wallet_says_are_reported_as_a_ledger_problem_not_as_low_balance(): void
    {
        $u = $this->user(0, 10);
        $rowId = $this->row($u, '4.0000', 2026, 5);
        Log::spy();

        $r = $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '10', 'select_type' => 'increment']);

        $this->assertSame('error', $r['type']);
        $this->assertStringContainsString('do not match the wallet', $r['content']);
        $this->assertStringNotContainsString('Low balance', $r['content']);
        $this->assertEquals('4.0000', DB::table('user_target_earnings')->where('id', $rowId)->value('cut_amount'));
        $this->assertSame(0, $this->moved($u));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_give_back_larger_than_what_was_paid_is_still_plain_low_balance(): void
    {
        $u = $this->user(0, 3);
        $this->row($u, '3.0000', 2026, 5);

        $r = $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '10', 'select_type' => 'increment']);

        $this->assertSame('error', $r['type']);
        $this->assertStringNotContainsString('do not match', $r['content']);
    }

    // ---- T-6: one log line per move -----------------------------------------------------------------------------

    public function test_every_move_leaves_one_log_line_so_a_double_press_can_be_told_apart(): void
    {
        $u = $this->user(100);
        Log::spy();

        $this->act(['id' => (string) $u->id, 'type' => 'user', 'amount' => '10', 'select_type' => 'decrement']);

        Log::shouldHaveReceived('info')->withArgs(fn ($m, $c = []) => $m === 'EarningsAction: moved' && ($c['target_id'] ?? null) === $u->id && ($c['amount'] ?? null) === '10.00')->once();
    }
}
