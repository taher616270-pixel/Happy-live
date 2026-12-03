<?php
namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The caller's transaction already read something (its snapshot exists) when a concurrent request commits the SAME key: the replay must still be answered. */
class ReplayStaleSnapshotTest extends TestCase
{
    private ?int $id = null;

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    public function test_replay_after_a_snapshot_taken_before_the_other_request_committed(): void
    {
        $this->id = DB::table('users')->insertGetId(['name' => 'mrs-' . uniqid(), 'uid' => 'MRS' . random_int(100000, 999999), 'coin_balance' => 70, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::findOrFail($this->id);
        $key = 'store:snap:' . $this->id;

        DB::beginTransaction();
        try {
            DB::table('users')->where('id', $this->id)->value('coin_balance');   // the caller read the cart / user: the RR snapshot exists now

            // the OTHER request (own connection) charged 30 under the same key and committed
            $cfg = config('database.connections.' . config('database.default'));
            $other = new \PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}", $cfg['username'], $cfg['password']);
            $other->exec("INSERT INTO user_coin_logs (user_id, type, sub_type, amount, amount_before, item_name, helper_amount, from_date, to_date, idempotency_key, created_at, updated_at) VALUES ({$this->id}, 'packs', 'consumption', -30, 100, 'x', 0, NOW(), NOW(), '{$key}', NOW(), NOW())");
            $other->exec("UPDATE users SET coin_balance = 70 WHERE id = {$this->id}");

            $r = FeatureCalls::call('wallet.charge_coins', null, $user, 30, 'packs', $key);
            $this->assertTrue($r['replayed']);
            $this->assertSame(70, $r['balance']);
            $this->assertEquals(70, DB::table('users')->where('id', $this->id)->value('coin_balance'), 'not charged twice');
        } finally {
            DB::rollBack();
        }
    }
}
