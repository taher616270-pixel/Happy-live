<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * WLT-3c: two REAL PHP processes credit the same receiver under the SAME key at the same instant: the diamonds land
 * once, exactly one line exists, one process reports CREDITED and the other REPLAYED. Real committed rows.
 */
class DiamondCreditRaceTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    private ?int $id = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['users.total_diamond_received']);
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        $this->id = DB::table('users')->insertGetId([
            'name' => 'wlt3c-race-' . uniqid(), 'uid' => 'WLT3CR' . random_int(100000, 999999), 'agency_id' => 0, 'type_user' => 0,
            'exchange_diamonds' => 100, 'total_diamond_received' => 100, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('user_diamond_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    public function test_the_same_key_from_two_processes_credits_once(): void
    {
        $worker = base_path('Modules/AgencyApp/Tests/Support/diamond_credit_worker.php');

        for ($round = 0; $round < 3; $round++) {
            DB::table('user_diamond_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->update(['exchange_diamonds' => 100, 'total_diamond_received' => 100]);
            $key = 'race:' . $round;

            $r = TwoProcessRace::run($worker, [$this->id, 30, $key], [$this->id, 30, $key], 1, ['ready' => true])[0];
            $out = [trim($r['a']['out']), trim($r['b']['out'])];
            $msg = 'round ' . $round . ': ' . json_encode($out);

            $this->assertContains('CREDITED', $out, $msg);
            $this->assertContains('REPLAYED', $out, $msg);
            $this->assertEquals(130, DB::table('users')->where('id', $this->id)->value('exchange_diamonds'), $msg);
            $this->assertEquals(130, DB::table('users')->where('id', $this->id)->value('total_diamond_received'), $msg);
            $this->assertSame(1, DB::table('user_diamond_logs')->where('user_id', $this->id)->where('idempotency_key', $key)->count(), $msg);
        }
    }

    public function test_two_different_keys_from_two_processes_both_land(): void
    {
        $worker = base_path('Modules/AgencyApp/Tests/Support/diamond_credit_worker.php');
        DB::table('user_diamond_logs')->where('user_id', $this->id)->delete();

        $r = TwoProcessRace::run($worker, [$this->id, 30, 'k:a'], [$this->id, 30, 'k:b'], 1, ['ready' => true])[0];

        $this->assertSame(['CREDITED', 'CREDITED'], [trim($r['a']['out']), trim($r['b']['out'])]);
        $this->assertEquals(160, DB::table('users')->where('id', $this->id)->value('exchange_diamonds'));
    }
}
