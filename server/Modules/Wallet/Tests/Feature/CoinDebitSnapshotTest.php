<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Tests\Support\NewGiftFlag;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/**
 * WLT-2 (Mariam P2): under REPEATABLE READ a caller already inside a transaction has read before a concurrent request
 * committed the SAME key. The retry must still be answered `replayed` (a locking read sees the committed row), not a
 * ModelNotFoundException (a 500). Real committed rows and a second real connection, so no DatabaseTransactions.
 */
class CoinDebitSnapshotTest extends TestCase
{
    private ?int $id = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL snapshot isolation');
        }
        $this->id = DB::table('users')->insertGetId(['name' => 'wlt2-snap-' . uniqid(), 'uid' => 'WLT2S' . random_int(100000, 999999), 'coin_balance' => 100, ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->id) {
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    private function otherConnection(): PDO
    {
        $c = config('database.connections.' . config('database.default'));
        $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s', $c['host'], $c['port'], $c['database']), $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ");

        return $pdo;
    }

    /** A concurrent request spends 30 under $key and commits, from a second connection. */
    private function concurrentSpend(string $key, string $type = 'family'): void
    {
        $pdo = $this->otherConnection();
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO user_coin_logs (user_id, type, sub_type, amount, amount_before, item_name, helper_amount, from_date, to_date, idempotency_key, created_at, updated_at) VALUES (?, ?, ?, -30, 100, NULL, 0, NOW(), NOW(), ?, NOW(), NOW())')
            ->execute([$this->id, $type, UserCoinLogType::from($type)->meta()['sub_type'], $key]);
        $pdo->prepare('UPDATE users SET coin_balance = coin_balance - 30 WHERE id = ?')->execute([$this->id]);
        $pdo->commit();
    }

    public function test_a_retry_after_a_concurrent_commit_is_a_replay_not_a_500(): void
    {
        DB::beginTransaction();
        // the caller read before the other request committed: its snapshot is fixed here
        $this->assertCount(0, DB::select('SELECT id FROM user_coin_logs WHERE user_id = ? AND idempotency_key = ?', [$this->id, 'snap']));

        $this->concurrentSpend('snap');

        $r = CoinDebit::charge(\App\Models\User::findOrFail($this->id), 30, UserCoinLogType::FAMILY, 'snap');
        DB::commit();

        $this->assertTrue($r->replayed, 'the retry was not answered from the committed row');
        $this->assertSame(70, $r->balanceAfter);
        $this->assertSame(70, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'), 'the retry moved coins');
    }

    public function test_the_same_for_a_grant(): void
    {
        DB::beginTransaction();
        $this->assertCount(0, DB::select('SELECT id FROM user_coin_logs WHERE user_id = ? AND idempotency_key = ?', [$this->id, 'snapc']));

        $pdo = $this->otherConnection();
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO user_coin_logs (user_id, type, sub_type, amount, amount_before, item_name, helper_amount, from_date, to_date, idempotency_key, created_at, updated_at) VALUES (?, ?, ?, 30, 100, NULL, 0, NOW(), NOW(), ?, NOW(), NOW())')
            ->execute([$this->id, 'admin_reward', UserCoinLogType::ADMIN_REWARD->meta()['sub_type'], 'snapc']);
        $pdo->prepare('UPDATE users SET coin_balance = coin_balance + 30 WHERE id = ?')->execute([$this->id]);
        $pdo->commit();

        $r = CoinCredit::creditWithReceipt(\App\Models\User::findOrFail($this->id), 30, UserCoinLogType::ADMIN_REWARD, null, 'snapc');
        DB::commit();

        $this->assertTrue($r->replayed);
        $this->assertSame(130, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'));
    }
}
