<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Entities\CoinLog;
use Modules\Wallet\Repositories\CoinLogRepository;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * coin_logs.user_type was migrated to FQCN (2025_09_09_104001) but the report readers still filtered on the legacy short values and returned zero rows.
 * The readers must match FQCN AND legacy rows (CoinLogRepository::getUserCoinLogs / getShippingAgencyCoinLogs), and must not leak the other party's rows.
 * (Adopted from Family's regression tests, 11-06; the shipping-agency class is only a stored string here, so no other feature is needed.)
 */
class CoinReportReadersFqcnAndLegacyTest extends TestCase
{
    use DatabaseTransactions;

    private const SHIPPING_AGENCY = 'Modules\PaymentGateways\Entities\ShippingAgency';

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('coin_logs')) {
            $this->markTestSkipped('required table `coin_logs` missing in the test DB.');
        }
    }

    private function makeUser(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'wlt-rep-' . uniqid(), 'uid' => 'WR' . random_int(100000, 999999) . random_int(10, 99), 'coin_balance' => 0, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function log(int $userId, string $type, int $coins, string $trx): CoinLog
    {
        return CoinLog::create([
            'user_id'        => $userId,
            'user_type'      => $type,
            'obtained_coins' => $coins,
            'method'         => 'strip',
            'status'         => 1,
            'trx'            => $trx . uniqid(),
        ]);
    }

    public function test_user_coin_report_returns_fqcn_and_legacy_rows(): void
    {
        $user = $this->makeUser();

        $fqcn   = $this->log($user->id, User::class, 100, 'qa-fqcn-');
        $legacy = $this->log($user->id, 'user', 50, 'qa-legacy-');
        // A shipping-agency row with the same numeric id must NOT leak in.
        $this->log($user->id, self::SHIPPING_AGENCY, 999, 'qa-agency-');

        Auth::login($user);
        $logs = (new CoinLogRepository())->getUserCoinLogs();
        Auth::logout();

        $ids = $logs->pluck('id')->all();
        $this->assertContains($fqcn->id, $ids, 'FQCN row must appear in the user coin report.');
        $this->assertContains($legacy->id, $ids, 'Pre-migration legacy row must still appear.');
        $this->assertCount(2, $ids, 'Shipping-agency rows must not leak into the user report.');
    }

    public function test_shipping_agency_coin_report_returns_fqcn_and_legacy_rows(): void
    {
        $agencyId = random_int(900000, 999999);

        $fqcn   = $this->log($agencyId, self::SHIPPING_AGENCY, 300, 'qa-sa-fqcn-');
        $legacy = $this->log($agencyId, 'shipping_agency', 200, 'qa-sa-legacy-');
        // A user row with the same numeric id must NOT leak in.
        $this->log($agencyId, User::class, 999, 'qa-sa-user-');

        $ids = (new CoinLogRepository())->getShippingAgencyCoinLogs($agencyId)->pluck('id')->all();

        $this->assertContains($fqcn->id, $ids);
        $this->assertContains($legacy->id, $ids);
        $this->assertCount(2, $ids, 'User rows must not leak into the shipping agency report.');
    }
}
