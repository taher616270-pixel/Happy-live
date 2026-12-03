<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Services\ChargeRepoService;

/**
 * Review 2026-11-03 (P2): the money writes this feature asks other features for (the host agency wallet's reserve / settle / adjust, the
 * earnings cut) failed OPEN when nobody answered: the debit was skipped and the coins were still given. They fail closed now.
 * Each test unregisters ONE call (a partial install) and states the safe outcome.
 */
class MoneyWritesFailClosedTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    private const RATE = 50;

    /** @var array<string,mixed> */
    private array $savedCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $p = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $p->setAccessible(true);
        $this->savedCalls = $p->getValue();
        $this->priceByConversion(ConvertRates::USER, self::RATE);
        $this->priceByConversion(ConvertRates::AGENT, self::RATE);   // no percent = no price = refused before the debit is reached: the tests of the debit need a price
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class, \App\Http\Middleware\GeneralBanMiddleware::class]);
    }

    protected function tearDown(): void
    {
        $p = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $p->setAccessible(true);
        $p->setValue(null, $this->savedCalls);
        parent::tearDown();
    }

    /** the agency fixtures write the agencies feature's own tables and columns: without that feature the test says so and skips, it never errors */
    private function requireAgencies(): void
    {
        if (! Schema::hasColumn('users', 'agency_id')
            || ! Schema::hasTable('agencies')
            || ! Schema::hasTable('agency_wallets')
            || ! Schema::hasTable('agent_earning_withdrawal_requests')
            || ! FeatureCalls::has('host_agencies.find_active')
            || ! FeatureCalls::has('host_agency_wallet.adjust_paid')) {
            $this->markTestSkipped('needs the agencies feature (users.agency_id, agency wallets, host agency calls), which is not installed in this run.');
        }
    }

    private function ownerWithWallet(float $balance): array
    {
        $this->requireAgencies();
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, (string) $balance, 'agency_commission');

        return [$owner->fresh(), $agencyId];
    }

    private function unregister(string $name): void
    {
        $p = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $p->setAccessible(true);
        $calls = $p->getValue();
        unset($calls[$name]);
        $p->setValue(null, $calls);
    }

    private function available(int $agencyId): float
    {
        $w = DB::table('agency_wallets')->where('agency_id', $agencyId)->first();

        return round((float) $w->balance - (float) $w->cut_amount - (float) $w->pending_amount, 2);
    }

    public function test_control_registered_calls_debit_and_credit_once(): void
    {
        [$owner, $agencyId] = $this->ownerWithWallet(100);
        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        Auth::login($owner);

        app(ChargeRepoService::class)->chargeDollarForOwner($owner, $receiver->id, 100);

        $this->assertSame(0.0, $this->available($agencyId));
        $this->assertSame(5000, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
    }

    public function test_no_debit_call_means_no_coins_to_a_user(): void
    {
        [$owner, $agencyId] = $this->ownerWithWallet(100);
        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        Auth::login($owner);
        $this->unregister('host_agency_wallet.adjust_paid');

        try {
            app(ChargeRepoService::class)->chargeDollarForOwner($owner, $receiver->id, 100);
            $this->fail('the transfer went through with nobody to debit the agency wallet');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('host_agency_wallet.adjust_paid', $e->getMessage());
        }

        $this->assertSame(0, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
        $this->assertSame(100.0, $this->available($agencyId));
    }

    public function test_no_debit_call_means_no_coins_to_a_shipping_agency(): void
    {
        [$owner, $agencyId] = $this->ownerWithWallet(100);
        $target = $this->insertAgency(['type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'app_owner_id' => $this->makeUser()->id]);
        Auth::login($owner);
        $this->unregister('host_agency_wallet.adjust_paid');

        try {
            app(ChargeRepoService::class)->chargeDollarForOwner_to_agency($owner, $target, 100);
            $this->fail('the transfer went through with nobody to debit the agency wallet');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('host_agency_wallet.adjust_paid', $e->getMessage());
        }

        $this->assertSame(0, (int) DB::table('agencies')->where('id', $target)->value('coins'));
        $this->assertSame(100.0, $this->available($agencyId));
    }

    public function test_no_earnings_cut_call_means_no_coins_for_a_user_to_user_transfer(): void
    {
        $sender = $this->makeUser(['coin_balance' => 0]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        $this->unregister('user_earnings.cut');
        $before = (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance');

        try {
            app(ChargeRepoService::class)->chargeTo($sender, $receiver, 10);
        } catch (\Throwable $e) {
        }

        $this->assertSame($before, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'), 'coins were given for an earnings cut nobody made');
        $this->expectException(\RuntimeException::class);
        \Modules\PaymentGateways\Support\UserEarnings::cut((int) $sender->id, 10);
    }
}
