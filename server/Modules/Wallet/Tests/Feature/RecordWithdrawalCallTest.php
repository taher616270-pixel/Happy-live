<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Tests\TestCase;

/**
 * `wallet.record_withdrawal`: the ledger line of an approved withdrawal, asked through the feature call so the engine of the withdrawal names no class of the
 * wallet. It is WithdrawalLedger::approved with its arguments in the same order; the answer is the group id of the operations (null when the ledger is off).
 */
class RecordWithdrawalCallTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.ledger_mode' => 'strict']);
        $this->user = User::create(['name' => 'rwc-' . uniqid(), 'uid' => 'RWC' . random_int(1000000, 9999999), 'email' => uniqid('rwc') . '@example.test']);
    }

    private function legs(int $requestId)
    {
        return DB::table(CoinLedger::TABLE)->where('ref_type', 'withdrawal')->where('ref_id', (string) $requestId)->orderBy('id')->get();
    }

    public function test_the_call_is_the_wallets_and_a_dollar_approval_writes_the_payout_the_fee_and_the_user_in_one_operation_that_sums_to_zero(): void
    {
        $this->assertTrue(FeatureCalls::has('wallet.record_withdrawal'));

        $group = FeatureCalls::require('wallet.record_withdrawal', 9001001, $this->user->id, 'qa_kind', false, '20', '20.00', '0.40', '19.60', '1', 7);

        $this->assertIsString($group);
        $legs = $this->legs(9001001);
        $this->assertCount(3, $legs);
        $this->assertSame(0, (int) $legs->sum('amount'));
        $this->assertSame(['usd'], $legs->pluck('unit')->unique()->values()->all());
        $this->assertSame(-200000, (int) $legs->firstWhere('user_id', $this->user->id)->amount);
        $this->assertSame(196000, (int) $legs->firstWhere('account_kind', 'burn')->amount);
        $this->assertSame(4000, (int) $legs->firstWhere('class', 'withdraw_fee')->amount);
        $this->assertSame(['qa_kind'], $legs->pluck('legacy_type')->unique()->values()->all());
        $this->assertSame([7], $legs->pluck('actor_admin_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame([$group], $legs->pluck('group_id')->unique()->values()->all(), 'the answer is the group id of the operations');
    }

    public function test_a_coin_approval_writes_the_coins_that_left_and_the_dollars_they_are_worth_tied_by_one_group(): void
    {
        $group = FeatureCalls::require('wallet.record_withdrawal', 9001002, $this->user->id, 'qa_coin_kind', true, '50000', '5.00', '0.10', '4.90', '10000', null);

        $legs = $this->legs(9001002);
        $this->assertCount(5, $legs);
        $this->assertSame([$group], $legs->pluck('group_id')->unique()->values()->all());
        $this->assertSame([-50000, 50000], $legs->where('unit', 'coin')->pluck('amount')->map(fn ($v) => (int) $v)->values()->all());
        $this->assertSame(0, (int) $legs->where('unit', 'usd')->sum('amount'));
        $this->assertNull($legs->first()->actor_admin_id, 'no admin named: none on the line');
    }

    public function test_with_the_ledger_off_nothing_is_written_and_the_answer_is_null(): void
    {
        config(['wallet.ledger_mode' => 'off']);

        $this->assertNull(FeatureCalls::require('wallet.record_withdrawal', 9001003, $this->user->id, 'qa_kind', false, '20', '20.00', '0.40', '19.60', '1', 7));
        $this->assertCount(0, $this->legs(9001003));
    }

    public function test_facts_that_do_not_add_up_are_refused_by_the_call_in_strict_and_write_nothing(): void
    {
        try {
            FeatureCalls::require('wallet.record_withdrawal', 9001004, $this->user->id, 'qa_kind', false, '20', '20.00', '0.40', '19.00', '1', 7);
            $this->fail('a payout that is not net plus fee was written');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('net plus its fee', $e->getMessage());
        }
        $this->assertCount(0, $this->legs(9001004));
    }

    /** the payout of an approved request is asked with `require` (a payout that was decided and not written is a loss), never `call` with a default */
    private static function asksWithADefault(string $source): bool
    {
        return preg_match('/FeatureCalls::call\(\s*[\'"]wallet\.record_withdrawal[\'"]/', $source) === 1;
    }

    public function test_nobody_asks_the_call_with_a_default_and_the_scan_sees_one_that_does(): void
    {
        $this->assertTrue(self::asksWithADefault("FeatureCalls::call('wallet.record_withdrawal', null, \$id)"), 'the scan sees a call with a default');
        $this->assertFalse(self::asksWithADefault("FeatureCalls::require('wallet.record_withdrawal', \$id)"));

        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ($file->getExtension() === 'php' && ! str_contains($path, '/Tests/') && self::asksWithADefault((string) file_get_contents($path))) {
                $bad[] = $path;
            }
        }
        $this->assertSame([], $bad, 'a feature asks wallet.record_withdrawal with call() and a default instead of require()');
    }

    public function test_the_arguments_are_cast_the_way_the_ledger_reads_them(): void
    {
        // an id and an amount that arrive as text (a row read from the requests table) are the same facts as the typed ones
        $group = FeatureCalls::require('wallet.record_withdrawal', '9001005', (string) $this->user->id, 'qa_kind', 0, '20', '20.00', '0.40', '19.60', '1', '7');

        $this->assertIsString($group);
        $legs = $this->legs(9001005);
        $this->assertCount(3, $legs);
        $this->assertSame(-200000, (int) $legs->firstWhere('user_id', $this->user->id)->amount);
    }
}
