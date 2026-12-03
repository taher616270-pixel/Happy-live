<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Tests\TestCase;

class RetiredGatewaysRemovalTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_03_100000_remove_the_retired_payment_gateways.php');
    }

    private function backup(): string
    {
        return storage_path('app/backups/retired_payment_gateways.json');
    }

    public function test_the_retired_rows_and_secrets_go_with_a_backup_and_the_live_ones_and_paid_history_stay(): void
    {
        File::delete($this->backup());
        $dead = PaymentCoin::create(['type' => 'zinipay', 'package_type' => 'user', 'title' => 'zz-dead', 'status' => 1]);
        $deadPack = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $dead->id]);
        $paidGateway = PaymentCoin::create(['type' => 'apple_pay', 'package_type' => 'user', 'title' => 'zz-paid', 'status' => 1]);
        $paidPack = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $paidGateway->id]);
        $live = PaymentCoin::firstOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'zz-live', 'status' => 1]);
        DB::table('settings')->insert(['key' => 'zinipay_api_key', 'value' => 'FIXTURE-DEAD', 'type' => 'payment', 'item_id' => $dead->id]);
        DB::table('coin_logs')->insert(['coin_id' => $paidPack->id, 'user_id' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertNull(PaymentCoin::find($dead->id));
        $this->assertNull(Coin::find($deadPack->id));
        $this->assertSame(0, DB::table('settings')->where('key', 'zinipay_api_key')->count());
        $this->assertNotNull(Coin::find($paidPack->id), 'a pack a paid order points at is kept');
        $this->assertSame(0, (int) PaymentCoin::find($paidGateway->id)->status, 'and its gateway is closed, not deleted');
        $this->assertNotNull(PaymentCoin::find($live->id));
        $this->assertFileExists($this->backup());

        $this->migration()->down();
        $this->assertNotNull(PaymentCoin::find($dead->id), 'down restores from the backup');
        $this->assertSame(1, DB::table('settings')->where('key', 'zinipay_api_key')->count());

        $this->migration()->up();
        $this->migration()->up();
        $this->assertNull(PaymentCoin::find($dead->id), 'running it twice is harmless');
        File::delete($this->backup());
    }
}
