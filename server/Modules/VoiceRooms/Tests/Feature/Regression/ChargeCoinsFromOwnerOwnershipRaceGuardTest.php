<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Helpers\Common;
use App\Models\User;
use Modules\VoiceRooms\Domain\Repositories\RoomEarningsRepository;
use Modules\VoiceRooms\Services\RoomEarningsToCoins;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MEDIUM-3 - chargeCoinsFromOwner ownership + room-salary double-spend guard.
 *
 * Target:
 *   Modules/VoiceRooms/Services/RoomEarningsToCoins.php::chargeCoinsFromOwner
 *   Modules/VoiceRooms/Domain/Repositories/RoomEarningsRepository.php::lockAndIncrementCutAmount
 *
 * Two bugs closed:
 *  (A) OWNERSHIP: the method converts a room's salary into coins for that room's
 *      owner (debit and credit are the SAME resolved user). Pre-fix any caller
 *      could pass a VICTIM's uid and burn the victim's withdrawable room salary
 *      into non-withdrawable coins. The fix rejects when the resolved user's id
 *      != the authenticated $userId ('this user not found').
 *  (B) RACE: the room-salary debit was a blind increment (no lock, no re-check).
 *      The fix uses lockAndIncrementCutAmount: lock unpaid room_target_earnings rows,
 *      re-check SUM(earning_usd - cut_amount) under the lock, then cut.
 *
 * Runs against real MySQL (see RegressionTestCase).
 */
class ChargeCoinsFromOwnerOwnershipRaceGuardTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['rooms', 'room_target_earnings', 'charges'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    /** @return array{0:User,1:int} [owner, roomId] whose unpaid room salary == $balance */
    private function makeOwnerWithRoomSalary(float $balance): array
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $roomId = DB::table('rooms')->insertGetId([
            'numid'      => 'N' . bin2hex(random_bytes(8)),
            'uid'        => $owner->id,
            'room_name'  => 'QA-ROOM',
            'type'       => 'audio',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('room_target_earnings')->insert([
            'room_id'    => $roomId,
            'earning_usd' => $balance,
            'cut_amount' => 0,
            'month'      => (int) date('m'),
            'year'       => (int) date('Y'),
            'is_paid'    => 0,
            'diamond'    => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner->fresh(), $roomId];
    }

    private function roomAvailable(int $roomId): float
    {
        return round((float) DB::table('room_target_earnings')
            ->where('room_id', $roomId)
            ->where('is_paid', 0)
            ->sum(DB::raw('earning_usd - cut_amount')), 2);
    }

    private function coinBalance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function expectedCoins(int $amount): int
    {
        $rate = (int) (Common::getConf('one_usd_value_in_coins') ?? 50);
        return $rate * $amount;
    }

    // ---- (A) ownership -----------------------------------------------------

    public function test_charging_another_users_room_salary_is_rejected(): void
    {
        [$owner, $roomId] = $this->makeOwnerWithRoomSalary(100.00);
        $attacker = $this->makeUser(['coin_balance' => 0]);
        Auth::login($attacker);

        $service = app(RoomEarningsToCoins::class);

        $threw = false;
        try {
            // attacker ($userId) tries to burn the OWNER's room salary (owner uid).
            $service->chargeCoinsFromOwner(50, $attacker->id, $owner->uid);
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('not found', $e->getMessage());
        }
        $this->assertTrue($threw, 'A caller may not charge a room salary that is not theirs.');

        $this->assertSame(100.00, $this->roomAvailable($roomId), "Victim's room salary must be untouched.");
        $this->assertSame(0, $this->coinBalance($owner->id), 'No coins minted to the victim.');
        $this->assertSame(0, $this->coinBalance($attacker->id), 'No coins minted to the attacker.');
    }

    // ---- (B) legit + race --------------------------------------------------

    public function test_legit_charge_cuts_room_salary_and_credits_owner(): void
    {
        $x = 100;
        [$owner, $roomId] = $this->makeOwnerWithRoomSalary((float) $x);
        Auth::login($owner);

        $service = app(RoomEarningsToCoins::class);
        $service->chargeCoinsFromOwner($x, $owner->id, $owner->uid);

        $this->assertSame(0.00, $this->roomAvailable($roomId), 'Room salary dropped by exactly the charge.');
        $this->assertSame((float) $x, (float) DB::table('room_target_earnings')->where('room_id', $roomId)->value('cut_amount'));
        $this->assertSame($this->expectedCoins($x), $this->coinBalance($owner->id), 'Owner credited coins = rate * amount, once.');
    }

    public function test_second_charge_after_drain_is_refused(): void
    {
        $x = 50;
        [$owner, $roomId] = $this->makeOwnerWithRoomSalary((float) $x);
        Auth::login($owner);

        $service = app(RoomEarningsToCoins::class);
        $service->chargeCoinsFromOwner($x, $owner->id, $owner->uid);
        $diAfterFirst = $this->coinBalance($owner->id);

        $threw = false;
        try {
            $service->chargeCoinsFromOwner(1, $owner->id, $owner->uid);
        } catch (\Throwable $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'A charge over a drained room salary MUST throw.');

        $this->assertSame((float) $x, (float) DB::table('room_target_earnings')->where('room_id', $roomId)->value('cut_amount'),
            'cut_amount stays X, never grows past the balance.');
        $this->assertSame(0.00, $this->roomAvailable($roomId), 'Room salary never goes negative.');
        $this->assertSame($diAfterFirst, $this->coinBalance($owner->id), 'No extra coins minted on the refused charge.');
    }

    public function test_repeated_charges_yield_exactly_one_success(): void
    {
        $x = 30;
        $attempts = 5;
        [$owner, $roomId] = $this->makeOwnerWithRoomSalary((float) $x);
        Auth::login($owner);

        $service = app(RoomEarningsToCoins::class);

        $successes = 0;
        for ($i = 0; $i < $attempts; $i++) {
            try {
                $service->chargeCoinsFromOwner($x, $owner->id, $owner->uid);
                $successes++;
            } catch (\Throwable $e) {
                // expected after the first
            }
            $this->assertGreaterThanOrEqual(0.00, $this->roomAvailable($roomId),
                "Room salary went negative on attempt {$i} — money was minted.");
        }

        $this->assertSame(1, $successes, "Exactly one of {$attempts} charges may succeed.");
        $this->assertSame((float) $x, (float) DB::table('room_target_earnings')->where('room_id', $roomId)->value('cut_amount'));
        $this->assertSame($this->expectedCoins($x), $this->coinBalance($owner->id), 'Owner credited exactly once.');
    }

    // ---- repo backstop -----------------------------------------------------

    public function test_repo_lockAndIncrement_refuses_over_available_and_empty(): void
    {
        $repo = app(RoomEarningsRepository::class);

        [$owner, $roomId] = $this->makeOwnerWithRoomSalary(10.00);

        // available (10) < amount (11) -> refused, nothing moves.
        $threw = false;
        try {
            DB::transaction(fn () => $repo->lockAndIncrementCutAmount($roomId, 11));
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('low balance', $e->getMessage());
        }
        $this->assertTrue($threw);
        $this->assertSame(0.00, (float) DB::table('room_target_earnings')->where('room_id', $roomId)->value('cut_amount'));

        // exact boundary allowed, then over-drain refused.
        DB::transaction(fn () => $repo->lockAndIncrementCutAmount($roomId, 10));
        $this->assertSame(0.00, $this->roomAvailable($roomId));

        $threw = false;
        try {
            DB::transaction(fn () => $repo->lockAndIncrementCutAmount($roomId, 1));
        } catch (\Throwable $e) {
            $threw = true;
        }
        $this->assertTrue($threw);

        // room with no unpaid rows -> refused.
        $emptyRoomId = DB::table('rooms')->insertGetId([
            'numid' => 'N' . bin2hex(random_bytes(8)), 'uid' => $owner->id, 'room_name' => 'EMPTY', 'type' => 'audio',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $threw = false;
        try {
            DB::transaction(fn () => $repo->lockAndIncrementCutAmount($emptyRoomId, 1));
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('low balance', $e->getMessage());
        }
        $this->assertTrue($threw, 'No unpaid room-salary rows => refused.');
    }
}
