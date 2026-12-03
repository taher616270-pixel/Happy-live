<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * GiftLedger::recordCarry() has no unique index behind it (no ALTER on gift_logs): what makes it once-only is the caller's lock on the
 * receiver's users row. Two real PHP processes, released together by a barrier file, each take that lock in their own transaction and
 * carry with the SAME key: one row is written, both answer its id. Real committed rows (no DatabaseTransactions: it would put both on one
 * connection and hide the race).
 */
class GiftCarryRaceTest extends TestCase
{
    /** @var list<int> */
    private array $userIds = [];

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('gift_logs')->whereIn('receiver_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        parent::tearDown();
    }

    public function test_two_processes_carrying_with_one_key_under_the_receivers_lock_write_one_row(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }

        $user = User::factory()->create(['notification_id' => null]);
        $this->userIds[] = $user->id;

        for ($round = 0; $round < 4; $round++) {
            DB::table('gift_logs')->where('receiver_id', $user->id)->delete();
            $args = [$user->id, 'race-' . $round];

            $r = TwoProcessRace::run(__DIR__ . '/../Support/gift_carry_race_worker.php', $args, $args, options: ['ready' => true])[0];
            $why = 'round ' . $round . ': ' . json_encode([$r['a']['out'], $r['b']['out']]) . ' ' . $r['a']['stderr'] . $r['b']['stderr'];

            foreach (['a', 'b'] as $side) {
                $this->assertSame(0, $r[$side]['exit'], "worker {$side} did not exit cleanly: " . $why);
                $this->assertFalse($r[$side]['timed_out'], "worker {$side} timed out: " . $why);
            }

            $rows = GiftLog::where('receiver_id', $user->id)->where('source_type', 'carry:race-' . $round)->get();
            $this->assertCount(1, $rows, 'one carry, not two: ' . $why);
            $this->assertSame((string) $rows[0]->id, $r['a']['out'], $why);
            $this->assertSame((string) $rows[0]->id, $r['b']['out'], $why);
        }
    }
}
