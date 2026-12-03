<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Helpers\WalletHelper;
use Tests\TestCase;

/**
 * agency.credit_commission is the dollar wallet's only way to pay an agency, and the only caller is WalletHelper::addAllBalancesByDiffs.
 * What it must do: credit a LIVE HOST agency once per (operation, role), skip a shipping or deleted agency, and leave the user's own
 * credit alone when the agencies feature is not there.
 */
class AgencyCommissionCreditTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'ac', 'uid' => 'AC' . random_int(1000000, 9999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function agency(int $type, bool $deleted = false): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => $type, 'owner_id' => 0, 'name' => 'ag' . uniqid(), 'status' => 1,
            'deleted_at' => $deleted ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function agencyBalance(int $agencyId): ?string
    {
        $v = DB::table('agency_wallets')->where('agency_id', $agencyId)->value('balance');

        return $v === null ? null : (string) $v;
    }

    public function test_a_retry_with_the_same_operation_id_credits_the_agency_and_the_user_once(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('agencies')) {
            $this->markTestSkipped('needs the agencies table (the agencies feature is not installed here)');
        }
        $user = $this->user();
        $agency = $this->agency(1);
        $new = ['user_target_earning' => 3, 'agency_target_earning' => 7];

        WalletHelper::addAllBalancesByDiffs($user, $new, null, $agency, 'system', 55, 'op:retry:1');
        WalletHelper::addAllBalancesByDiffs($user, $new, null, $agency, 'system', 55, 'op:retry:1');

        $this->assertSame('7.00', $this->agencyBalance($agency));
        $this->assertSame('3.00', (string) DB::table('users_wallets')->where('user_id', $user)->value('balance'));
        $this->assertSame(1, DB::table('agency_wallet_logs')->where('agency_id', $agency)->where('operation_key', 'op:retry:1')->count());
    }

    public function test_a_shipping_agency_and_a_deleted_agency_get_no_wallet(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('agencies')) {
            $this->markTestSkipped('needs the agencies table (the agencies feature is not installed here)');
        }
        $user = $this->user();
        $shipping = $this->agency(2);
        $gone = $this->agency(1, deleted: true);

        WalletHelper::addAllBalancesByDiffs($user, ['agency_target_earning' => 9], null, $shipping, 'system', 1, 'op:ship:1');
        WalletHelper::addAllBalancesByDiffs($user, ['agency_target_earning' => 9], null, $gone, 'system', 1, 'op:gone:1');

        $this->assertNull($this->agencyBalance($shipping));
        $this->assertNull($this->agencyBalance($gone));
    }

    public function test_without_the_agencies_feature_the_user_credit_lands_and_no_agency_wallet_is_made(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('agencies')) {
            $this->markTestSkipped('needs the agencies table (the agencies feature is not installed here)');
        }
        $user = $this->user();
        $agency = $this->agency(1);
        $ref = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $ref->setAccessible(true);
        $saved = $ref->getValue();
        $without = $saved;
        unset($without['agency.credit_commission']);
        $ref->setValue(null, $without);

        try {
            WalletHelper::addAllBalancesByDiffs($user, ['user_target_earning' => 4, 'agency_target_earning' => 6], null, $agency, 'system', 2, 'op:noag:1');
        } finally {
            $ref->setValue(null, $saved);
        }

        $this->assertSame('4.00', (string) DB::table('users_wallets')->where('user_id', $user)->value('balance'));
        $this->assertNull($this->agencyBalance($agency));
    }
}
