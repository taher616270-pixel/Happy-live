<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\AccountForfeit;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\ForfeitCall;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * The review of the call `wallet.record_forfeit` (Mariam, 11-13): a live account is refused (A1), a balance of the wallet is recorded by the wallet only and one key per
 * feature and thing (A2), the call and AccountForfeit write the same key so one balance is one line (A3), the lines carry the amount, unit, reason and the coins' value (M8, M13).
 */
class ForfeitCallAttackTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        (new CoinRate())->change(10000, '10000', 1);
    }

    private function account(bool $deleted, int $coins = 500): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'fa-' . uniqid(), 'uid' => 'FA' . random_int(1000000, 9999999), 'coin_balance' => $coins, 'exchange_diamonds' => 0, ...NewGiftFlag::zero(),
            'deleted_at' => $deleted ? now()->subDays(400) : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_settler_asking_with_require_is_known_by_its_feature_like_one_asking_with_call(): void
    {
        $u = $this->account(true);

        $viaRequire = DB::transaction(fn () => FeatureCalls::require('wallet.record_forfeit', $u, 'coins', 9, 'account_deleted_balance', ForfeitCall::key($u, 'wallet', 'balance')));
        $viaCall = DB::transaction(fn () => FeatureCalls::call('wallet.record_forfeit', null, $u, 'coins', 9, 'account_deleted_balance', ForfeitCall::key($u, 'wallet', 'balance')));

        $this->assertNotNull($viaRequire, 'require is a caller the wallet knows: the record is not refused');
        $this->assertSame($viaRequire, $viaCall, 'the same key from the same feature is the same line');
    }

    /** a fresh port with no declared feature, so only the settlers a test registers run */
    private function port(): \App\Support\Account\AccountForfeiters
    {
        $port = new \App\Support\Account\AccountForfeiters();
        $this->app->instance(\App\Support\Account\AccountForfeiters::class, $port);
        \App\Support\Account\AccountForfeiters::declaredBy(fn () => []);
        $this->beforeApplicationDestroyed(fn () => \App\Support\Account\AccountForfeiters::declaredBy(null));

        return $port;
    }

    private function recordLive(int $u): mixed
    {
        return FeatureCalls::require('wallet.record_forfeit', $u, 'coins', 9, 'account_deleted_balance', ForfeitCall::key($u, 'wallet', 'balance'));
    }

    private function burnedLines(int $u): int
    {
        return DB::table(CoinLedger::TABLE)->where('user_id', $u)->where('class', 'burn_forfeit')->where('leg_no', 1)->count();
    }

    public function test_the_settler_of_the_feature_records_on_a_live_user_of_its_own_delete_through_require(): void
    {
        $u = $this->account(false);
        $port = $this->port();
        $port->register('wallet', 'user', function (int $id) use ($u): array {
            $this->assertNotNull($this->recordLive($u));

            return [];
        });

        $port->run('user', $u);

        $this->assertSame(1, $this->burnedLines($u));
    }

    public function test_code_of_another_feature_cannot_write_on_a_user_or_on_an_entity_inside_a_settler_that_is_not_its_own(): void
    {
        $u = $this->account(false);
        $port = $this->port();
        // the agency delete is open and the running settler is the wallet's; the code that records says it is ANOTHER feature (the caller is read from the asking class: here it is given)
        $port->register('wallet', 'agency', function (int $id) use ($u): array {
            // 1) as a user: the live user is not being deleted by that feature
            try {
                ForfeitCall::run($u, 'coins', 9, 'account_deleted_balance', ForfeitCall::key($u, 'some_other', 'balance'), null, 'some_other');
                $this->fail('another feature recorded a profit on a live user');
            } catch (\LogicException) {
            }
            // 2) as the entity, with the key of the entity: the entity is the settler's feature only
            try {
                ForfeitCall::run(null, 'coins', 9, 'account_deleted_balance', ForfeitCall::key($id, 'some_other', 'balance', null, 'agency'), null, 'some_other');
                $this->fail('another feature wrote on the account of an entity whose settler is not its own');
            } catch (\InvalidArgumentException|\LogicException) {
            }

            return [];
        });

        $port->run('agency', 4242);

        $this->assertSame(0, $this->burnedLines($u));
        $this->assertNull($this->entityLine('agency', 4242), 'nothing on the account of the agency');
    }

    /** @return object|null the first leg of the line of an entity's give-up (its own account, no user) */
    private function entityLine(string $kind, int $id): ?object
    {
        return DB::table(CoinLedger::TABLE)->where('class', 'burn_forfeit')->where('leg_no', 1)->where('account_kind', $kind)->where('account_ref', (string) $id)->first();
    }

    private function recordOnEntity(string $subject, int $entityId, mixed $user, int $coins = 9, string $thing = 'balance'): mixed
    {
        return FeatureCalls::require('wallet.record_forfeit', $user, 'coins', $coins, 'account_deleted_' . $thing, ForfeitCall::key($entityId, 'wallet', $thing, null, $subject));
    }

    public function test_the_settler_of_an_agency_writes_on_the_account_of_the_agency_and_not_on_a_user(): void
    {
        $stranger = $this->account(false);
        $port = $this->port();
        $port->register('wallet', 'agency', function (int $id) use ($stranger): array {
            // the user given is a live stranger: it is not read, the line is the agency's
            $this->recordOnEntity('agency', $id, $stranger);

            return [];
        });

        $port->run('agency', 4243);

        $line = $this->entityLine('agency', 4243);
        $this->assertNotNull($line, 'the line is on the account of the agency');
        $this->assertNull($line->user_id);
        $this->assertSame(-9, (int) $line->amount);
        $this->assertSame(0, $this->burnedLines($stranger), 'nothing on the user that was named');
        $this->assertSame('forfeit:agency:4243:1:wallet:balance', $line->idempotency_key);
    }

    public function test_the_same_entity_number_as_a_user_is_another_line_and_a_bd_has_its_own_account(): void
    {
        $u = $this->account(false);
        $port = $this->port();
        $port->register('wallet', 'agency', function (int $id): array {
            $this->recordOnEntity('agency', $id, null);

            return [];
        });
        $port->register('wallet', 'bd', function (int $id): array {
            $this->recordOnEntity('bd', $id, null);

            return [];
        });

        $port->run('agency', $u);
        $port->run('bd', $u);

        $this->assertNotNull($this->entityLine('agency', $u));
        $this->assertNotNull($this->entityLine('bd', $u));
        $this->assertSame(0, $this->burnedLines($u), 'agency N and bd N are not user N');
    }

    public function test_outside_a_settling_a_live_user_is_refused_whoever_asks(): void
    {
        $u = $this->account(false);
        $this->port();

        try {
            $this->recordLive($u);
            $this->fail('recorded on a live user with no delete open');
        } catch (\LogicException|\InvalidArgumentException) {
        }
        $this->assertSame(0, $this->burnedLines($u));
    }

    public function test_a_user_settling_is_for_that_user_only(): void
    {
        $u = $this->account(false);
        $other = $this->account(false);
        $port = $this->port();
        $port->register('wallet', 'user', function (int $id) use ($other): array {
            $this->recordLive($other);

            return [];
        });

        try {
            $port->run('user', $u);
            $this->fail('the delete of one user recorded on another');
        } catch (\App\Support\Account\AccountForfeitRefused) {
        }

        $this->assertSame(0, $this->burnedLines($other));
    }

    public function test_a_late_settling_of_an_entity_that_is_not_gone_is_refused_and_one_of_a_gone_entity_records_on_its_account(): void
    {
        $u = $this->account(false);
        $port = $this->port();
        $gone = false;
        $port->gone('wallet', 'agency', function (int $id) use (&$gone): bool {
            return $gone;
        });

        try {
            $port->late('wallet', 'agency', 7001, fn () => $this->recordOnEntity('agency', 7001, $u, 9, 'late_credit_1'));
            $this->fail('a late settling opened for an entity that is not gone');
        } catch (\LogicException) {
        }
        $this->assertNull($this->entityLine('agency', 7001));

        $gone = true;
        $port->late('wallet', 'agency', 7001, fn () => $this->recordOnEntity('agency', 7001, $u, 9, 'late_credit_1'));
        $this->assertNotNull($this->entityLine('agency', 7001), 'the late credit is on the account of the agency');
        $this->assertSame(0, $this->burnedLines($u));

        // a second late credit of the same entity is its own line (its key carries what identifies the credit); the same credit again is the same line
        $port->late('wallet', 'agency', 7001, fn () => $this->recordOnEntity('agency', 7001, $u, 5, 'late_credit_2'));
        $port->late('wallet', 'agency', 7001, fn () => $this->recordOnEntity('agency', 7001, $u, 5, 'late_credit_2'));
        $this->assertSame(2, DB::table(CoinLedger::TABLE)->where('class', 'burn_forfeit')->where('leg_no', 1)->where('account_kind', 'agency')->where('account_ref', '7001')->count());

        // a late settling of a user who is not deleted opens nothing either
        try {
            $port->late('wallet', 'user', $u, fn () => $this->recordLive($u));
            $this->fail('late for a live user');
        } catch (\LogicException) {
        }
        $this->assertSame(0, $this->burnedLines($u));
    }

    private function give(int $u, string $unit, mixed $amount, string $thing, ?string $feature = null, mixed $usd = null): mixed
    {
        return DB::transaction(fn () => $feature === null
            ? FeatureCalls::call('wallet.record_forfeit', null, $u, $unit, $amount, 'account_deleted_' . $thing, ForfeitCall::key($u, 'wallet', $thing), $usd)
            : ForfeitCall::run($u, $unit, $amount, 'account_deleted_' . $thing, ForfeitCall::key($u, $feature, $thing), $usd, $feature));
    }

    private function burned(int $u, string $unit): int
    {
        return (int) -DB::table(CoinLedger::TABLE)->where('user_id', $u)->where('class', 'burn_forfeit')->where('unit', $unit)->where('leg_no', 1)->sum('amount');
    }

    public function test_A1_a_live_account_is_refused_and_nothing_is_written(): void
    {
        $u = $this->account(false);

        try {
            $this->give($u, 'coins', 500, 'agency_gold');
            $this->fail('a live account was given up');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('not being deleted', $e->getMessage());
        }
        $this->assertSame(0, $this->burned($u, 'coin'));
        $this->assertSame(500, (int) DB::table('users')->where('id', $u)->value('coin_balance'));
    }

    public function test_A1_a_deleted_account_is_accepted(): void
    {
        $u = $this->account(true);

        $this->assertNotNull($this->give($u, 'coins', 500, 'agency_gold'));
        $this->assertSame(500, $this->burned($u, 'coin'));
    }

    public function test_the_caller_of_the_call_is_the_feature_whose_class_asked(): void
    {
        $probe = new class() {
            public function ask(): ?string
            {
                return FeatureCalls::call('probe.caller', null);
            }
        };
        FeatureCalls::register('probe.caller', 'wallet', fn () => ForfeitCall::callerFeature());
        $this->assertNull($probe->ask(), 'a class of no feature (anonymous, of the base) is no feature');
        $this->assertSame('wallet', (fn () => FeatureCalls::call('probe.caller', null))->call($this), 'a class of the wallet module is the wallet');
    }

    public function test_A2_a_balance_of_the_wallet_is_recorded_by_the_wallet_only(): void
    {
        $u = $this->account(true);

        foreach (['coins', 'user_diamonds', 'dollars'] as $thing) {
            try {
                $this->give($u, $thing === 'dollars' ? 'usd' : ($thing === 'coins' ? 'coins' : 'diamonds'), $thing === 'dollars' ? '1' : 5, $thing, 'gifts');
                $this->fail("{$thing} was recorded by another feature");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('only the wallet', $e->getMessage());
            }
        }
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $u)->count());
        $this->assertNotNull($this->give($u, 'coins', 5, 'coins'), 'the wallet itself records it');
    }

    public function test_A2_the_key_carries_the_feature_and_the_thing_so_the_same_balance_under_another_thing_is_not_a_second_burn_of_one_feature(): void
    {
        $u = $this->account(true);

        $this->give($u, 'coins', 500, 'agency_gold', 'gifts');
        $this->give($u, 'coins', 500, 'agency_gold', 'gifts');
        $this->assertSame(500, $this->burned($u, 'coin'), 'the same feature and thing: one line');
        $this->give($u, 'coins', 7, 'agency_gold', 'family');
        $this->assertSame(507, $this->burned($u, 'coin'), 'another feature with the same thing name is its own balance');
        $keys = DB::table(CoinLedger::TABLE)->where('user_id', $u)->where('leg_no', 1)->pluck('idempotency_key')->all();
        sort($keys);
        $this->assertSame([ForfeitCall::key($u, 'family', 'agency_gold'), ForfeitCall::key($u, 'gifts', 'agency_gold')], $keys);
    }

    public function test_a_key_of_another_feature_is_not_accepted_for_the_asking_one(): void
    {
        $u = $this->account(true);

        $this->expectException(\InvalidArgumentException::class);
        DB::transaction(fn () => ForfeitCall::run($u, 'coins', 5, 'account_deleted_x', ForfeitCall::key($u, 'family', 'x'), null, 'gifts'));
    }

    public function test_A3_the_call_then_AccountForfeit_is_one_line_for_one_balance(): void
    {
        $u = $this->account(true);

        $first = $this->give($u, 'coins', 500, 'coins');
        $given = AccountForfeit::forfeit($u);

        $this->assertSame(500, $given['coins']);
        $this->assertSame(500, $this->burned($u, 'coin'), 'one burn, not two');
        $this->assertSame($first, DB::table(CoinLedger::TABLE)->where('user_id', $u)->where('leg_no', 1)->value('txn_id'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $u)->value('coin_balance'));
    }

    public function test_A3_AccountForfeit_then_the_call_is_a_replay(): void
    {
        $u = $this->account(true);

        AccountForfeit::forfeit($u);
        $rows = DB::table(CoinLedger::TABLE)->where('user_id', $u)->count();

        $this->assertNotNull($this->give($u, 'coins', 500, 'coins'));
        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->where('user_id', $u)->count());
        $this->expectException(IdempotencyKeyConflict::class);
        $this->give($u, 'coins', 501, 'coins');
    }

    public function test_M8_the_replay_compares_the_unit_and_the_reason_not_only_the_amount(): void
    {
        $u = $this->account(true);
        $this->give($u, 'coins', 700, 'thing');

        try {
            $this->give($u, 'usd', '0.0700', 'thing');
            $this->fail('the same number in another unit was a replay');
        } catch (IdempotencyKeyConflict) {
            $this->addToAssertionCount(1);
        }

        $u2 = $this->account(true);
        CoinLedger::recordForfeit($u2, 'coin', 700, 'account_deleted_other_reason', 10000.0, 700, ForfeitCall::key($u2, 'wallet', 'thing'));
        $this->expectException(IdempotencyKeyConflict::class);
        $this->give($u2, 'coins', 700, 'thing');
    }

    public function test_M13_the_dollar_value_of_the_coins_is_the_days_price(): void
    {
        $u = $this->account(true);
        (new CoinRate())->change(7000, '7000', 1);

        $this->give($u, 'coins', 14000, 'coins');

        $leg = DB::table(CoinLedger::TABLE)->where('user_id', $u)->where('leg_no', 1)->first();
        $this->assertSame([20000, 7000.0], [(int) $leg->usd_value, (float) $leg->rate_n], '14000 coins at 7000 = 2 dollars = 20000 units');
    }

    public function test_the_old_restore_period_no_longer_gates_AccountForfeit_and_the_command_keeps_working(): void
    {
        $u = $this->account(true);
        DB::table('users')->where('id', $u)->update(['deleted_at' => now()->subDay()]);

        $this->assertSame(500, AccountForfeit::forfeit($u)['coins']);
        $this->assertSame(0, AccountForfeit::forfeit($u)['coins'], 'a second run finds zero and writes nothing');
        $this->assertSame(500, $this->burned($u, 'coin'));
    }
}
