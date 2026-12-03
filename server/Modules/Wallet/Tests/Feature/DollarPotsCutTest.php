<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Support\DollarPots;
use Tests\TestCase;

/**
 * What a payer can pay and the cut: `DollarPots::available` and `DollarPots::cut` for the wallet's own kinds (user, agency: their wallet row) and for a kind a
 * feature registered with its own two functions. The cut is inside the caller's transaction, after the lock, never above what is available, and a refusal writes nothing.
 */
class DollarPotsCutTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DollarPots::flush();
    }

    protected function tearDown(): void
    {
        DollarPots::flush();
        parent::tearDown();
    }

    private function userWallet(string $balance, string $cut = '0'): int
    {
        $id = DB::table('users')->insertGetId(['name' => 'pc-' . uniqid(), 'uid' => 'PC' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function cutOf(int $userId): string
    {
        return (string) DB::table('users_wallets')->where('user_id', $userId)->value('cut_amount');
    }

    public function test_a_user_pot_pays_its_balance_less_what_was_cut_and_the_cut_adds_to_cut_amount(): void
    {
        $id = $this->userWallet('50.00', '10.00');

        $this->assertTrue(DollarPots::lock('user', $id));
        $this->assertSame('40.00', DollarPots::available('user', $id));
        DollarPots::cut('user', $id, '15.5');

        $this->assertSame('25.50', $this->cutOf($id));
        $this->assertSame('24.50', DollarPots::available('user', $id));
    }

    public function test_a_cut_over_what_is_available_is_refused_and_writes_nothing_and_the_exact_rest_is_allowed(): void
    {
        $id = $this->userWallet('50.00', '10.00');

        try {
            DollarPots::cut('user', $id, '40.01');
            $this->fail('a cut over the available was taken');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('holds less than the cut', $e->getMessage());
        }
        $this->assertSame('10.00', $this->cutOf($id), 'nothing written');

        DollarPots::cut('user', $id, '40');
        $this->assertSame('50.00', $this->cutOf($id));
        $this->assertSame('0.00', DollarPots::available('user', $id));
    }

    public function test_an_account_without_a_wallet_and_a_bad_amount_are_refused(): void
    {
        $id = $this->userWallet('50.00');
        $none = (int) DB::table('users')->insertGetId(['name' => 'pc-none', 'uid' => 'PN' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);

        try {
            DollarPots::cut('user', $none, '1');
            $this->fail('a cut of an account with no pot');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('does not exist', $e->getMessage());
        }
        foreach (['0', '-1', '1e3', '', '1.00001', '01x', ' 1'] as $bad) {
            try {
                DollarPots::cut('user', $id, $bad);
                $this->fail("'{$bad}' was cut");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // a wallet column keeps cents: a fraction of a cent is refused, not rounded into a different cut
        try {
            DollarPots::cut('user', $id, '1.005');
            $this->fail('half a cent was cut');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('0.00', $this->cutOf($id));
    }

    public function test_the_cut_of_the_own_pot_carries_its_own_test_for_what_is_held_so_a_hold_that_arrives_between_the_read_and_the_cut_is_never_spent(): void
    {
        $id = $this->userWallet('100.00');
        DB::table('users_wallets')->where('user_id', $id)->update(['pending_amount' => '80.00']);
        // the function the pot is registered with, called as the cut calls it after a read that saw no hold: only its own statement stands between the hold and the cut
        $ownCut = new \ReflectionMethod(\Modules\Wallet\Support\WalletOwnPots::class, 'cut');
        $cut = $ownCut->invoke(null, 'users_wallets', 'user_id');

        try {
            $cut($id, '30.00');
            $this->fail('a cut spent the dollars held for a withdrawal');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('holds less than the cut', $e->getMessage());
        }
        $this->assertSame('0.00', $this->cutOf($id), 'nothing written');

        $cut($id, '20.00');
        $this->assertSame('20.00', $this->cutOf($id), 'what is free is cut');
    }

    public function test_the_agency_pot_is_cut_the_same_way_on_its_own_wallet_row(): void
    {
        if (! Schema::hasTable('agency_wallets')) {
            $this->markTestSkipped('needs agency_wallets (the agencies feature)');
        }
        $agency = 910000 + random_int(1, 80000);
        DB::table('agency_wallets')->insert(['agency_id' => $agency, 'balance' => '20.00', 'cut_amount' => '0', 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        DollarPots::cut('agency', $agency, '12.25');
        $this->assertSame('7.75', DollarPots::available('agency', $agency));
        try {
            DollarPots::cut('agency', $agency, '7.76');
            $this->fail('over the agency pot');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('12.25', (string) DB::table('agency_wallets')->where('agency_id', $agency)->value('cut_amount'));
    }

    public function test_what_is_held_for_a_withdrawal_is_not_available_and_a_cut_cannot_spend_it_again(): void
    {
        $id = $this->userWallet('100.00');
        \Modules\Wallet\Helpers\WalletHelper::reserve($id, '80', 'withdrawal', 1);

        $this->assertSame('20.00', DollarPots::available('user', $id), 'the 80 held for the request are not payable');
        try {
            DollarPots::cut('user', $id, '100');
            $this->fail('a cut spent the dollars held for a withdrawal');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('holds less than the cut', $e->getMessage());
        }
        $this->assertSame('0.00', $this->cutOf($id), 'nothing written');

        DollarPots::cut('user', $id, '20');
        $this->assertSame('0.00', DollarPots::available('user', $id));
        \Modules\Wallet\Helpers\WalletHelper::settleReservation($id, '80', true, 'withdrawal', 1);
        $row = DB::table('users_wallets')->where('user_id', $id)->first();
        $this->assertLessThanOrEqual((float) $row->balance, (float) $row->cut_amount + (float) $row->pending_amount, 'the dollars are spent once: cut and held never pass the balance');
    }

    public function test_the_agency_pot_does_not_pay_what_is_held_for_its_withdrawal_either(): void
    {
        if (! Schema::hasTable('agency_wallets')) {
            $this->markTestSkipped('needs agency_wallets (the agencies feature)');
        }
        $agency = 920000 + random_int(1, 70000);
        // the hold of a request, as the wallet writes it (reserve): the amount stays in balance and moves to pending_amount
        DB::table('agency_wallets')->insert(['agency_id' => $agency, 'balance' => '100.00', 'cut_amount' => '0', 'pending_amount' => '80.00', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('20.00', DollarPots::available('agency', $agency));
        try {
            DollarPots::cut('agency', $agency, '100');
            $this->fail('a cut spent the dollars held for a withdrawal');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('0.00', (string) DB::table('agency_wallets')->where('agency_id', $agency)->value('cut_amount'));
        DollarPots::cut('agency', $agency, '20');
        $this->assertSame('20.00', (string) DB::table('agency_wallets')->where('agency_id', $agency)->value('cut_amount'));
    }

    public function test_a_wallet_below_zero_pays_nothing_and_the_refusal_is_the_runtime_one(): void
    {
        $id = $this->userWallet('10.00', '30.00');

        $this->assertSame('0', DollarPots::available('user', $id), 'a decimal string, never a negative one');
        try {
            DollarPots::cut('user', $id, '1');
            $this->fail('a wallet below zero paid');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('holds less than the cut', $e->getMessage());
        }
    }

    public function test_a_kind_nobody_registered_or_registered_without_a_cut_is_refused(): void
    {
        foreach (['nobody', 'bd', ''] as $kind) {
            try {
                DollarPots::cut($kind, 1, '1');
                $this->fail("'{$kind}' was cut");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('cannot be cut', $e->getMessage());
            }
            try {
                DollarPots::available($kind, 1);
                $this->fail("'{$kind}' has an available");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('has no available', $e->getMessage());
            }
        }
        DollarPots::register('partner', fn (int $id) => true, 'qa');
        $this->expectException(\InvalidArgumentException::class);
        DollarPots::cut('partner', 1, '1');
    }

    public function test_available_and_cut_are_given_together_and_a_second_owner_cannot_take_the_kind(): void
    {
        try {
            DollarPots::register('partner', fn (int $id) => true, 'qa', null, fn (int $id) => '1');
            $this->fail('available without a cut');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            DollarPots::register('partner', fn (int $id) => true, 'qa', null, null, fn (int $id, string $usd) => null);
            $this->fail('a cut without an available');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertFalse(DollarPots::has('partner'), 'the refused registrations left nothing');

        DollarPots::register('partner', fn (int $id) => true, 'qa', null, fn (int $id) => '5', fn (int $id, string $usd) => null);
        try {
            DollarPots::register('partner', fn (int $id) => true, 'someone_else', null, fn (int $id) => '5', fn (int $id, string $usd) => null);
            $this->fail('another owner took the kind');
        } catch (\LogicException $e) {
            $this->assertStringContainsString("already registered by 'qa'", $e->getMessage());
        }
    }

    public function test_a_registered_kind_is_locked_then_read_then_cut_and_a_refused_cut_never_reaches_its_function(): void
    {
        $order = [];
        DollarPots::register(
            'partner',
            function (int $id) use (&$order) {
                $order[] = 'lock';

                return true;
            },
            'qa',
            null,
            function (int $id) use (&$order): string {
                $order[] = 'available';

                return '5.5';
            },
            function (int $id, string $usd) use (&$order): void {
                $order[] = 'cut ' . $usd;
            }
        );

        DollarPots::cut('partner', 7, '5.5');
        $this->assertSame(['lock', 'available', 'cut 5.5'], $order);

        $order = [];
        try {
            DollarPots::cut('partner', 7, '5.5001');
            $this->fail('over the available');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(['lock', 'available'], $order, 'the cut of the feature was never called');
    }

    public function test_an_available_that_is_not_a_plain_decimal_string_is_a_bug_of_the_feature_not_a_cut(): void
    {
        foreach ([5, 5.5, '1e2', '-1', null, ' 5'] as $bad) {
            DollarPots::register('partner', fn (int $id) => true, 'qa', null, fn (int $id) => $bad, fn (int $id, string $usd) => null);
            try {
                DollarPots::cut('partner', 1, '1');
                $this->fail('a bad available was accepted: ' . var_export($bad, true));
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
