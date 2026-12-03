<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Services\PaymentRefunds;

/**
 * The rule of the owner (2026-11-21 for Google Play, 2026-11-25 for every gateway): a purchase a gateway or the bank took back is recorded and told to the admin,
 * and nothing of the buyer's balance, ledger or order is touched. The tests of each gateway ask the same three things the same way.
 */
trait AssertsRefundRecorded
{
    protected function adminNotices(): int
    {
        return Schema::hasTable('admin_notifications') ? DB::table('admin_notifications')->count() : -1;
    }

    /** a delivered order of a buyer who still holds his coins: balance 120000 and the order done (status 1) */
    protected function deliveredOrder(string $method, string $trx, int $coins = 90000, float $usd = 99.99): array
    {
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'coin_balance' => 120000]);
        $logId = (int) DB::table('coin_logs')->insertGetId(['obtained_coins' => $coins, 'user_id' => $user->id, 'user_type' => User::class, 'method' => $method, 'donor_id' => 0, 'donor_type' => 0, 'status' => 1, 'trx' => $trx, 'paid_usd' => $usd, 'created_at' => now(), 'updated_at' => now()]);

        return [$user, $logId];
    }

    /** @return array{int, int, int, int} the balance, the ledger lines, the order rows and the order status of a buyer */
    protected function untouched(User $user, int $logId): array
    {
        return [
            (int) DB::table('users')->where('id', $user->id)->value('coin_balance'),
            DB::table('f_wallet__coin_ledger')->where('user_id', $user->id)->count(),
            DB::table('coin_logs')->where('user_id', $user->id)->count(),
            (int) DB::table('coin_logs')->where('id', $logId)->value('status'),
        ];
    }

    /** the one row of this gateway for this buyer, with what was delivered, his balance then, and told to the admin */
    protected function assertRefundRow(string $gateway, User $user, int $logId, string $event): object
    {
        $row = DB::table(PaymentRefunds::TABLE)->where('gateway', $gateway)->where('user_id', $user->id)->sole();
        $this->assertSame($logId, (int) $row->coin_log_id);
        $this->assertSame(90000, (int) $row->coins);
        $this->assertSame('99.99', (string) $row->usd);
        $this->assertSame(120000, (int) $row->balance_at_record, 'his balance when it was recorded');
        $this->assertSame($event, $row->event);
        $this->assertNotNull($row->confirmed_at, 'the gateway itself said it: confirmed on arrival');

        return $row;
    }
}
