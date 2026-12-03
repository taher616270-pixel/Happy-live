<?php

namespace Modules\Mall\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#646 (from #645): buying a ware one already owns EXTENDS the pack; the decision "does he own
 * one" was made from a read before the transaction and `packs` has no unique key, so two purchases of the same ware
 * landing together both wrote a row: two packs, two charges, the second never extending the first. The holder's row is
 * now locked and the pack read again under it; the purchase that finds one is rolled back whole and placed as the
 * extension it is.
 *
 * Real committed rows and two real PHP processes released together (no DatabaseTransactions: one connection would hide it).
 */
class MallBuyConcurrentSameWareTest extends TestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $wares = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        foreach (['wares', 'packs', 'users', 'user_coin_logs'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->fail("table {$t} is missing in the test database: run php artisan migrate against it.");
            }
        }
    }

    protected function tearDown(): void
    {
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('packs')->whereIn('user_id', $this->users)->delete();
        DB::table('wares')->whereIn('id', $this->wares)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        parent::tearDown();
    }

    private function user(int $coinBalance): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coinBalance]);
        $this->users[] = $u->id;

        return $u->fresh();
    }

    private function ware(): int
    {
        return $this->wares[] = (int) DB::table('wares')->insertGetId([
            'type' => 4, 'get_type' => 4, 'name' => 'race-ware', 'price' => 100, 'expire' => 1, 'enable' => 1, 'level' => null,
            'num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<string> */
    private function race(array $args): array
    {
        $r = TwoProcessRace::run(base_path('Modules/Mall/Tests/Support/mall_purchase_race_worker.php'), $args, $args, 1, ['ready' => true])[0];

        foreach (['a', 'b'] as $side) {
            $this->assertSame(0, $r[$side]['exit'], "worker {$side} did not exit cleanly: " . $r[$side]['stderr']);
            $this->assertFalse($r[$side]['timed_out'], "worker {$side} timed out");
        }

        return [trim($r['a']['out']), trim($r['b']['out'])];
    }

    private function packsOf(int $userId, int $wareId): \Illuminate\Support\Collection
    {
        return DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->whereNull('deleted_at')->get();
    }

    public function test_two_simultaneous_purchases_of_a_ware_he_does_not_own_make_one_pack_and_extend_it(): void
    {
        $ware = $this->ware();

        for ($round = 0; $round < 4; $round++) {
            $buyer = $this->user(1000);
            $outs = $this->race(['buy', $buyer->id, $ware]);
            $why = 'round ' . $round . ': ' . json_encode($outs);

            $this->assertSame(['ok', 'ok'], $outs, $why);
            $packs = $this->packsOf($buyer->id, $ware);
            $this->assertCount(1, $packs, "one pack for one ware, not two: {$why}");
            $this->assertSame(2, (int) $packs->first()->days, "the second purchase extended the first (1 + 1 days): {$why}");
            $this->assertSame(800, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'), "both were paid: {$why}");
            $this->assertSame(2, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count(), "both are in the ledger (#652): {$why}");
        }
    }

    public function test_with_the_balance_for_one_exactly_one_goes_through_and_there_is_one_pack(): void
    {
        $ware = $this->ware();

        for ($round = 0; $round < 3; $round++) {
            $buyer = $this->user(100);
            $outs = $this->race(['buy', $buyer->id, $ware]);
            $why = 'round ' . $round . ': ' . json_encode($outs);

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), $why);
            $this->assertSame(1, count(array_filter($outs, fn ($o) => str_starts_with($o, 'refused'))), $why);
            $this->assertCount(1, $this->packsOf($buyer->id, $ware), $why);
            $this->assertSame(0, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'), $why);
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count(), $why);
        }
    }

    public function test_two_different_senders_gifting_the_same_ware_to_one_receiver_make_one_pack(): void
    {
        $ware = $this->ware();

        for ($round = 0; $round < 3; $round++) {
            $receiver = $this->user(0);
            $payerA = $this->user(1000);
            $payerB = $this->user(1000);

            // two processes, two DIFFERENT payers: the worker takes the payer from the argv of its own side
            $r = TwoProcessRace::run(
                base_path('Modules/Mall/Tests/Support/mall_purchase_race_worker.php'),
                ['send', $payerA->id, $ware, $receiver->id],
                ['send', $payerB->id, $ware, $receiver->id],
                1,
                ['ready' => true]
            )[0];
            $outs = [trim($r['a']['out']), trim($r['b']['out'])];
            $why = 'round ' . $round . ': ' . json_encode($outs) . ' ' . $r['a']['stderr'] . $r['b']['stderr'];

            $this->assertSame(['ok', 'ok'], $outs, $why);
            $this->assertCount(1, $this->packsOf($receiver->id, $ware), "one pack for the receiver: {$why}");
            $this->assertSame(1800, (int) DB::table('users')->whereIn('id', [$payerA->id, $payerB->id])->sum('coin_balance'), "both senders paid 100 each: {$why}");
        }
    }
}
