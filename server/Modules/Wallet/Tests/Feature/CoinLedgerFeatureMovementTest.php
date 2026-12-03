<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Services\Ledger\LedgerEntry;
use Tests\TestCase;

/**
 * `CoinLedger::recordFeature`: a movement of a feature's own coin account (a prize pool) with no user in it. Two legs that sum to zero, a closed list of classes, a
 * locked shape for the account, the key (account, key) that makes a repeat the same operation, and the same shadow / strict / off modes as the rest of the ledger.
 */
class CoinLedgerFeatureMovementTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.ledger_mode' => 'strict']);
    }

    private function key(): string
    {
        return 'fm-' . bin2hex(random_bytes(6));
    }

    /** @return list<object> */
    private function legs(string $txn): array
    {
        return DB::table(CoinLedger::TABLE)->where('txn_id', $txn)->orderBy('leg_no')->get()->all();
    }

    public function test_feeding_a_pool_writes_two_legs_that_sum_to_zero_and_no_user(): void
    {
        $key = $this->key();

        $txn = CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 500, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key, 7, 1500);

        $legs = $this->legs($txn);
        $this->assertCount(2, $legs);
        $this->assertSame(0, array_sum(array_map(fn ($l) => (int) $l->amount, $legs)));
        [$pool, $other] = $legs;
        $this->assertSame(['feature', 'pool:lucky', null, 500, 1500, $key, 'mint_free', 'lucky_gifts', 'pool_feed', 7], [$pool->account_kind, $pool->account_ref, $pool->user_id, (int) $pool->amount, (int) $pool->balance_after, $pool->idempotency_key, $pool->class, $pool->feature, $pool->reason, (int) $pool->actor_admin_id]);
        $this->assertSame(['mint', 'lucky_feed', null, -500, null, null], [$other->account_kind, $other->account_ref, $other->user_id, (int) $other->amount, $other->balance_after, $other->idempotency_key]);
        $this->assertSame(['mint', 'lucky_feed'], [$pool->counterparty_kind, $pool->counterparty_ref]);
    }

    public function test_the_sweep_of_what_is_left_to_a_burn_account_is_a_burn_final_movement(): void
    {
        $txn = CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', -300, 'burn_final', 'burn:lucky_app_profit', 'pool_sweep', $this->key());

        [$pool, $other] = $this->legs($txn);
        $this->assertSame([-300, 'burn_final'], [(int) $pool->amount, $pool->class]);
        $this->assertSame(['burn', 'lucky_app_profit', 300], [$other->account_kind, $other->account_ref, (int) $other->amount]);
    }

    public function test_the_other_side_may_be_another_account_of_a_feature(): void
    {
        $txn = CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', -40, 'transfer', 'pool:jackpot', 'pool_move', $this->key());

        [, $other] = $this->legs($txn);
        $this->assertSame(['feature', 'pool:jackpot', 40], [$other->account_kind, $other->account_ref, (int) $other->amount]);
    }

    public function test_the_same_account_and_key_again_is_the_same_operation_and_writes_nothing(): void
    {
        $key = $this->key();
        $first = CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 500, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key);
        $rows = DB::table(CoinLedger::TABLE)->count();

        $again = CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 500, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key);

        $this->assertSame($first, $again);
        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->count());
    }

    /** @dataProvider anotherMovement */
    public function test_the_same_key_for_another_movement_is_a_conflict_and_writes_nothing(int $delta, string $class, string $counter): void
    {
        $key = $this->key();
        CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 500, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key);
        $rows = DB::table(CoinLedger::TABLE)->count();

        try {
            CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', $delta, $class, $counter, 'pool_feed', $key);
            $this->fail('another movement under the same key was taken');
        } catch (IdempotencyKeyConflict) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->count());
    }

    public static function anotherMovement(): array
    {
        return [
            'other amount' => [501, 'mint_free', 'mint:lucky_feed'],
            'other side' => [500, 'mint_free', 'mint:other_feed'],
        ];
    }

    public function test_the_same_key_for_another_account_is_another_operation(): void
    {
        $key = $this->key();

        $a = CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 500, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key);
        $b = CoinLedger::recordFeature('lucky_gifts', 'pool:other', 500, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key);

        $this->assertNotSame($a, $b);
    }

    /** @dataProvider refusals */
    public function test_a_movement_that_is_not_plain_is_refused_and_writes_nothing(string $feature, string $account, int $delta, string $class, string $counter, string $reason, string $key): void
    {
        $rows = DB::table(CoinLedger::TABLE)->count();

        try {
            CoinLedger::recordFeature($feature, $account, $delta, $class, $counter, $reason, $key === 'GOOD' ? $this->key() : $key);
            $this->fail('a movement that is not plain was written');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->count());
    }

    public static function refusals(): array
    {
        $ok = ['lucky_gifts', 'pool:lucky', 5, 'mint_free', 'mint:lucky_feed', 'pool_feed', 'GOOD'];
        $with = function (int $i, mixed $value) use ($ok): array {
            $row = $ok;
            $row[$i] = $value;

            return $row;
        };

        return [
            'zero' => $with(2, 0),
            'no feature' => $with(0, ''),
            'a feature with capitals' => $with(0, 'Lucky'),
            'an account without a kind' => $with(1, 'lucky'),
            'an account with capitals' => $with(1, 'Pool:lucky'),
            'an account that is the other side' => $with(1, 'mint:lucky'),
            'an account that is a user' => $with(1, 'user:5'),
            'an account that is an entity' => $with(1, 'region:3'),
            'an account with a space' => $with(1, 'pool:lu cky'),
            'an unknown class' => $with(3, 'free_money'),
            'no class' => $with(3, ''),
            'mint_paid wallet only' => [...$ok, 3 => 'mint_paid', 2 => 9999999],
            'mint_dollar wallet only' => $with(3, 'mint_dollar'),
            'mint_exchange wallet only' => $with(3, 'mint_exchange'),
            'burn_forfeit wallet only' => [...$ok, 3 => 'burn_forfeit', 2 => -5, 4 => 'burn:lucky_app_profit'],
            'mint_free against a burn side' => $with(4, 'burn:lucky_app_profit'),
            'mint_free that takes from the account' => $with(2, -5),
            'burn_final that gives to the account' => [...$ok, 3 => 'burn_final', 4 => 'burn:lucky_app_profit'],
            'burn_final against a mint side' => [...$ok, 3 => 'burn_final', 2 => -5],
            'burn_partner against a mint side' => [...$ok, 3 => 'burn_partner', 2 => -5],
            'transfer against a mint side' => $with(3, 'transfer'),
            'transfer against a burn side' => [...$ok, 3 => 'transfer', 4 => 'burn:lucky_app_profit'],
            'an account of a kind nobody allowed (usr)' => $with(1, 'usr:5'),
            'an account of a kind nobody allowed (bd)' => $with(1, 'bd:7'),
            'a side of a kind nobody allowed' => [...$ok, 3 => 'transfer', 4 => 'bd:7'],
            'a side that is nothing' => $with(4, 'nobody'),
            'a side that is the account itself' => [...$ok, 3 => 'transfer', 4 => 'pool:lucky'],
            'a side that is a user' => $with(4, 'user:5'),
            'a reason with a space' => $with(5, 'a b'),
            'no reason' => $with(5, ''),
            'a key with a space' => $with(6, 'a b'),
            'an empty key' => $with(6, ''),
        ];
    }

    public function test_the_modes_off_writes_nothing_shadow_logs_a_bad_movement_and_strict_throws(): void
    {
        $rows = DB::table(CoinLedger::TABLE)->count();

        config(['wallet.ledger_mode' => 'off']);
        $this->assertNull(CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 5, 'mint_free', 'mint:lucky_feed', 'pool_feed', $this->key()));
        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->count());

        config(['wallet.ledger_mode' => 'shadow']);
        $this->assertNull(CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 0, 'mint_free', 'mint:lucky_feed', 'pool_feed', $this->key()), 'a bad movement is logged, not thrown');
        $this->assertNotNull(CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 5, 'mint_free', 'mint:lucky_feed', 'pool_feed', $this->key()), 'a good one is written');

        config(['wallet.ledger_mode' => 'strict']);
        $this->expectException(\InvalidArgumentException::class);
        CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 0, 'mint_free', 'mint:lucky_feed', 'pool_feed', $this->key());
    }

    public function test_a_movement_joins_the_callers_transaction_and_goes_with_its_rollback(): void
    {
        $key = $this->key();
        $rows = DB::table(CoinLedger::TABLE)->count();

        try {
            DB::transaction(function () use ($key) {
                CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 5, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key);
                throw new \RuntimeException('the caller fails after the movement');
            });
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->count());
        $this->assertNotNull(CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', 5, 'mint_free', 'mint:lucky_feed', 'pool_feed', $key), 'the key was not spent by the rolled back movement');
    }

    public function test_the_players_legs_and_the_pools_own_legs_are_on_one_account_and_its_balance_is_their_sum(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'fm-' . uniqid(), 'uid' => 'FM' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $coinGame = UserCoinLogType::COIN_GAME;
        $account = 'pool:sum' . bin2hex(random_bytes(3));

        // the player's bet into the pool, the player's win out of it, then the feature's own feed and sweep
        $bet = CoinLedger::record(new LedgerEntry($id, -200, 800, $coinGame, null, null, 'transfer', $account));
        $win = CoinLedger::record(new LedgerEntry($id, 50, 850, $coinGame, null, null, 'transfer', $account));
        CoinLedger::recordFeature('lucky_gifts', $account, 500, 'mint_free', 'mint:lucky_feed', 'pool_feed', $this->key());
        CoinLedger::recordFeature('lucky_gifts', $account, -100, 'burn_final', 'burn:lucky_app_profit', 'pool_sweep', $this->key());

        $this->assertSame(200 - 50 + 500 - 100, (int) DB::table(CoinLedger::TABLE)->where('account_kind', 'feature')->where('account_ref', $account)->sum('amount'), 'the pool: 200 in, 50 out, 500 fed, 100 swept');
        foreach ([$bet, $win] as $txn) {
            $legs = $this->legs((string) $txn);
            $this->assertSame(['user', 'feature'], [$legs[0]->account_kind, $legs[1]->account_kind]);
            $this->assertSame($account, $legs[1]->account_ref, 'the name of the account is kept, not turned into the name of a feature');
            $this->assertSame(['feature', $account], [$legs[0]->counterparty_kind, $legs[0]->counterparty_ref]);
            $this->assertSame(0, (int) $legs[0]->amount + (int) $legs[1]->amount);
        }
    }

    public function test_what_leaves_the_circulation_is_written_on_the_pool_with_the_class_of_its_side(): void
    {
        $account = 'pool:cls' . bin2hex(random_bytes(3));

        $app = CoinLedger::recordFeature('lucky_gifts', $account, -70, 'burn_final', 'burn:lucky_app_profit', 'pool_app', $this->key());
        $host = CoinLedger::recordFeature('lucky_gifts', $account, -30, 'burn_partner', 'burn:lucky_host_diamonds', 'pool_host', $this->key());
        $short = CoinLedger::recordFeature('lucky_gifts', $account, 20, 'mint_free', 'mint:lucky_shortfall', 'pool_shortfall', $this->key());

        $this->assertSame(['burn_final', 'burn_partner', 'mint_free'], array_map(fn ($t) => $this->legs((string) $t)[0]->class, [$app, $host, $short]));
        $this->assertSame(-80, (int) DB::table(CoinLedger::TABLE)->where('account_ref', $account)->sum('amount'));
    }

    public function test_the_same_key_for_another_class_of_the_same_side_is_a_conflict(): void
    {
        $key = $this->key();
        CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', -5, 'burn_final', 'burn:lucky_app_profit', 'pool_app', $key);

        $this->expectException(IdempotencyKeyConflict::class);
        CoinLedger::recordFeature('lucky_gifts', 'pool:lucky', -5, 'burn_partner', 'burn:lucky_app_profit', 'pool_app', $key);
    }

    public function test_a_user_and_a_pool_trade_as_transfer_whatever_the_type_says_and_no_other_class_is_taken(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'fm-' . uniqid(), 'uid' => 'FM' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $account = 'pool:usr' . bin2hex(random_bytes(3));
        $rows = DB::table(CoinLedger::TABLE)->count();

        // no class given: the type's own class (burn_partner for a lucky gift) is not used against a pool, it is a transfer
        $bet = CoinLedger::record(new LedgerEntry($id, -9, 91, UserCoinLogType::LUCKY_GIFT, null, null, null, $account));
        $this->assertSame('transfer', $this->legs((string) $bet)[0]->class);

        foreach (['burn_partner', 'mint_free', 'mint_paid', 'burn_final'] as $class) {
            try {
                CoinLedger::record(new LedgerEntry($id, -9, 91, UserCoinLogType::LUCKY_GIFT, null, null, $class, $account));
                $this->fail("{$class} was written against a pool");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($rows + 2, DB::table(CoinLedger::TABLE)->count(), 'only the transfer was written');
    }

    /** @dataProvider shapesNobodyAllowed */
    public function test_record_refuses_a_side_of_a_shape_nobody_allowed(string $counterparty): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'fm-' . uniqid(), 'uid' => 'FM' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $rows = DB::table(CoinLedger::TABLE)->count();

        try {
            CoinLedger::record(new LedgerEntry($id, -9, 91, UserCoinLogType::COIN_GAME, null, null, 'transfer', $counterparty));
            $this->fail("the side '{$counterparty}' was taken");
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->count());
    }

    public static function shapesNobodyAllowed(): array
    {
        return [['usr:5'], ['bd:7'], ['pool:Lucky'], ['pool:'], ['pool:a b'], ['region:3']];
    }

    public function test_a_feature_reaches_it_through_the_call_without_naming_the_wallet(): void
    {
        $txn = FeatureCalls::call('wallet.record_feature_movement', null, 'lucky_gifts', 'pool:lucky', 12, 'mint_free', 'mint:lucky_feed', 'pool_feed', $this->key());

        $this->assertCount(2, $this->legs((string) $txn));
    }
}
