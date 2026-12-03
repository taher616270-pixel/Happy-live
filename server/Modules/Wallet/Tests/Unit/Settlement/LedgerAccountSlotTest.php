<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit\Settlement;

use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use App\Features\ManifestSlots;
use Modules\Wallet\Settlement\SettlementHooks;
use PHPUnit\Framework\TestCase;

/** The `ledger_accounts` slot is the wallet's: moved from the base validator's test with its rule. */
final class LedgerAccountSlotTest extends TestCase
{
    protected function setUp(): void
    {
        ManifestSlots::flush();
        SettlementHooks::register();
    }

    protected function tearDown(): void
    {
        ManifestSlots::flush();
    }

    private function codes(array $m): array
    {
        $v = (new FeatureValidator(null, FirstPartyCatalogue::none()))->validate($m);

        return array_values(array_unique(array_column($v, 'code')));
    }

    private function manifest(array $over = []): array
    {
        return array_replace_recursive([
            'contract' => '2.1', 'slug' => 'gifts', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'gifts::feature.name'], 'description' => ['key' => 'gifts::feature.description'],
            'slots' => ['ledger_accounts' => [['id' => 'pool.gifts.prizes', 'kind' => 'pool', 'label_key' => 'gifts::ledger.prizes']]],
        ], $over);
    }

    public function test_ledger_account_must_live_under_pool_slug(): void
    {
        $m = $this->manifest();
        $m['slots']['ledger_accounts'] = [['id' => 'revenue.gifts']];
        $this->assertSame(['ledger_account_name'], $this->codes($m));
        $m['slots']['ledger_accounts'] = [['id' => 'pool.wallet.hack']];
        $this->assertSame(['ledger_account_name'], $this->codes($m));
        // an addon may post under its parent's namespace
        $a = $this->manifest(['slug' => 'gifts_lucky', 'kind' => 'addon', 'parent' => 'gifts', 'name' => ['key' => 'gifts_lucky::n'], 'description' => ['key' => 'gifts_lucky::d']]);
        $a['slots'] = ['ledger_accounts' => [['id' => 'pool.gifts.lucky_pot']]];
        $this->assertSame([], $this->codes($a));
    }
}
