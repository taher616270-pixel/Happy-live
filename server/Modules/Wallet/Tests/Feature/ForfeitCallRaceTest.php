<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two deletions of one account at the same instant, each with the snapshot of its transaction taken before the other one wrote: one line and two answers that are the same
 * line (the second waits on the account's row, then sees the first line); never a deadlock error.
 */
class ForfeitCallRaceTest extends TestCase
{
    private ?int $id = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        (new CoinRate())->change(10000, '10000', 1);
        $this->id = (int) DB::table('users')->insertGetId(['name' => 'ffr-' . uniqid(), 'uid' => 'FFR' . random_int(1000000, 9999999), 'coin_balance' => 0, 'exchange_diamonds' => 0, ...NewGiftFlag::zero(), 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    public function test_two_deletions_of_one_account_write_one_line_and_both_succeed(): void
    {
        $r = TwoProcessRace::run(base_path('Modules/Wallet/Tests/Support/forfeit_call_race_worker.php'), [$this->id, 'coins', 700, 2000], [$this->id, 'coins', 700, 2000], 1, ['timeout' => 120, 'ready' => true])[0];
        $out = json_encode([$r['a'], $r['b']]);

        $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('user_id', $this->id)->where('class', 'burn_forfeit')->where('leg_no', 1)->count(), $out);
        $this->assertStringStartsWith('OK', trim($r['a']['out']), $out);
        $this->assertStringStartsWith('OK', trim($r['b']['out']), $out);
        $this->assertSame(trim($r['a']['out']), trim($r['b']['out']), 'the same line answers both: ' . $out);
    }
}
