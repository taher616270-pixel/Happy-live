<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Entities\CoinLog;
use Tests\TestCase;

/**
 * A purchase (coin_logs row) made now carries the rate it was made at (rate_n) and keeps it through the later delivery. The column belongs to
 * the payment gateways' migration; this test adds it when the database has not got it yet (the same add-only statement), so it runs in a base
 * where that migration has not been applied. Committed rows (the ALTER commits), removed at the end.
 */
class CoinLogWritesTheRateTest extends TestCase
{
    private array $ids = [];

    private ?string $originalRate = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('coin_logs')) {
            $this->markTestSkipped('needs coin_logs (the payment gateways feature is not installed here)');
        }
        if (! Schema::hasColumn('coin_logs', 'rate_n')) {
            DB::statement('ALTER TABLE coin_logs ADD COLUMN rate_n DECIMAL(20,6) NULL DEFAULT NULL, ADD COLUMN fee_percent DECIMAL(5,2) NULL DEFAULT NULL');
        }
        $this->originalRate = DB::table('configs')->where('name', 'one_usd_value_in_coins')->value('value');
        $has = DB::table('configs')->where('name', 'one_usd_value_in_coins')->exists();
        $has ? DB::table('configs')->where('name', 'one_usd_value_in_coins')->update(['value' => '7000']) : DB::table('configs')->insert(['name' => 'one_usd_value_in_coins', 'value' => '7000', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
    }

    protected function tearDown(): void
    {
        if ($this->ids !== []) {
            DB::table('coin_logs')->whereIn('id', $this->ids)->delete();
        }
        $this->originalRate === null
            ? DB::table('configs')->where('name', 'one_usd_value_in_coins')->delete()
            : DB::table('configs')->where('name', 'one_usd_value_in_coins')->update(['value' => $this->originalRate]);
        \Illuminate\Support\Facades\Cache::flush();
        parent::tearDown();
    }

    public function test_a_new_purchase_row_carries_the_rate_and_the_delivery_keeps_it(): void
    {
        $log = CoinLog::create(['paid_usd' => 1, 'obtained_coins' => 7000, 'user_id' => 1, 'method' => 'stripe', 'trx' => 'rate-' . uniqid(), 'status' => 0, 'user_type' => 'user']);
        $this->ids[] = $log->id;

        $this->assertEquals(7000, (float) DB::table('coin_logs')->where('id', $log->id)->value('rate_n'));

        DB::table('configs')->where('name', 'one_usd_value_in_coins')->update(['value' => '5000']);
        \Illuminate\Support\Facades\Cache::flush();
        $log->update(['status' => 1]);

        $this->assertEquals(7000, (float) DB::table('coin_logs')->where('id', $log->id)->value('rate_n'), 'a later delivery does not re-price the purchase');
    }
}
