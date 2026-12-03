<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\CoinReclaim;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Services\Ledger\LedgerEntry;
use Modules\Wallet\Support\CoinLedgerClasses;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * L1 (shadow): every coin movement through CoinCredit / CoinDebit / CoinReclaim / AdminBalanceAdjustment writes two legs
 * that sum to zero into f_wallet__coin_ledger next to the old user_coin_logs line, and the table is append-only.
 */
class CoinLedgerTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable(CoinLedger::TABLE)) {
            $this->fail('f_wallet__coin_ledger is missing: the migration 2026_11_12_100000 has not run on this database');
        }
    }

    private function user(int $coins = 100): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'ledger-' . ++$this->seq, 'uid' => 'LDG' . random_int(100000, 999999) . $this->seq, 'coin_balance' => $coins, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function legs(int $userId)
    {
        $txns = DB::table(CoinLedger::TABLE)->where('user_id', $userId)->pluck('txn_id');

        return DB::table(CoinLedger::TABLE)->whereIn('txn_id', $txns)->orderBy('id')->get();
    }

    public function test_a_credit_writes_two_legs_that_sum_to_zero_next_to_the_old_line(): void
    {
        $u = $this->user(100);

        CoinCredit::credit($u, 25, UserCoinLogType::ADMIN_REWARD, null, 'prize:ledger-1');

        $legs = $this->legs($u->id);
        $this->assertCount(2, $legs);
        $this->assertSame(0, (int) $legs->sum('amount'));
        $user = $legs->firstWhere('leg_no', 1);
        $this->assertSame(25, (int) $user->amount);
        $this->assertSame(125, (int) $user->balance_after);
        $this->assertSame('mint_free', $user->class);
        $this->assertSame('prize:ledger-1', $user->idempotency_key);
        $other = $legs->firstWhere('leg_no', 2);
        $this->assertSame('mint', $other->account_kind);
        $this->assertNull($other->user_id);
        $line = DB::table('user_coin_logs')->where('user_id', $u->id)->first();
        $this->assertNotNull($line, 'the old line is still written (shadow)');
        $this->assertSame((int) $line->id, (int) $user->legacy_id);
    }

    public function test_a_replay_of_a_credit_key_writes_no_second_ledger_pair(): void
    {
        $u = $this->user();

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD, null, 'prize:ledger-replay');
        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD, null, 'prize:ledger-replay');

        $this->assertCount(2, $this->legs($u->id));
        $this->assertSame(110, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }

    public function test_a_keyless_credit_is_recorded_too_and_a_balance_only_add_is_not(): void
    {
        $u = $this->user();

        CoinCredit::credit($u, 7, UserCoinLogType::DAILY_GIFT);
        CoinCredit::add($u, 5);

        $legs = $this->legs($u->id);
        $this->assertCount(2, $legs);
        $this->assertSame(7, (int) $legs->firstWhere('leg_no', 1)->amount);
    }

    public function test_a_debit_writes_a_negative_user_leg_replays_once_and_a_changed_amount_conflicts(): void
    {
        $u = $this->user(100);

        $first = CoinDebit::charge($u, 30, UserCoinLogType::VIP, 'vip:ledger-1');
        $again = CoinDebit::charge($u, 30, UserCoinLogType::VIP, 'vip:ledger-1');

        $this->assertFalse($first->replayed);
        $this->assertTrue($again->replayed);
        $legs = $this->legs($u->id);
        $this->assertCount(2, $legs);
        $this->assertSame(0, (int) $legs->sum('amount'));
        $user = $legs->firstWhere('leg_no', 1);
        $this->assertSame(-30, (int) $user->amount);
        $this->assertSame(70, (int) $user->balance_after);
        $this->assertSame('burn_final', $user->class);
        $this->assertSame('vip', $user->feature);

        $this->expectException(IdempotencyKeyConflict::class);
        CoinDebit::charge($u, 31, UserCoinLogType::VIP, 'vip:ledger-1');
    }

    public function test_a_reclaim_and_an_admin_adjustment_are_recorded(): void
    {
        $u = $this->user(100);

        $this->assertTrue(CoinReclaim::reclaim($u, 40, UserCoinLogType::COIN_GAME));
        $legs = $this->legs($u->id);
        $this->assertCount(2, $legs);
        $this->assertSame(-40, (int) $legs->firstWhere('leg_no', 1)->amount);
        $this->assertSame(60, (int) $legs->firstWhere('leg_no', 1)->balance_after);

        AdminBalanceAdjustment::record($u->id, -10, 60, 'ten characters reason', 7);
        $adj = DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->where('legacy_type', 'admin_adjustment')->first();
        $this->assertSame('burn_adjust', $adj->class);
        $this->assertSame(7, (int) $adj->actor_admin_id);
    }

    public function test_a_merged_type_still_writes_one_ledger_pair_per_movement(): void
    {
        $u = $this->user(100);

        $this->assertTrue(CoinReclaim::reclaim($u, 5, UserCoinLogType::COIN_GAME));
        $this->assertTrue(CoinReclaim::reclaim($u, 6, UserCoinLogType::COIN_GAME));

        $this->assertSame(2, DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->where('leg_no', 1)->count(), 'one user leg per movement, though the old line is merged');
        $this->assertSame([-5, -6], DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->orderBy('id')->pluck('amount')->map(fn ($v) => (int) $v)->all());
    }

    public function test_an_entity_sale_writes_two_entity_legs_that_sum_to_zero_and_an_admin_charge_is_a_priced_mint(): void
    {
        CoinLedger::recordEntity('region:5', -1000, 'transfer', 'country:9', 4000, 'region_sells_to_country', null, null, 3);
        $txn = DB::table(CoinLedger::TABLE)->where('account_ref', 'region:5')->value('txn_id');
        $legs = DB::table(CoinLedger::TABLE)->where('txn_id', $txn)->orderBy('leg_no')->get();
        $this->assertCount(2, $legs);
        $this->assertSame(0, (int) $legs->sum('amount'));
        $this->assertSame(['entity', 'entity'], $legs->pluck('account_kind')->all());
        $this->assertSame(['region:5', 'country:9'], $legs->pluck('account_ref')->all());
        $this->assertSame(4000, (int) $legs[0]->balance_after);

        CoinLedger::recordEntity('country:9', 500, 'mint_paid', 'mint:sale', 500, 'admin_charge', 10000.0, 500000, 3);
        $mint = DB::table(CoinLedger::TABLE)->where('account_ref', 'country:9')->where('class', 'mint_paid')->first();
        $this->assertSame(500000, (int) $mint->usd_value);
        $this->assertEquals(10000, (float) $mint->rate_n);
    }

    public function test_an_entity_movement_with_a_bad_account_or_class_is_refused_in_strict_mode(): void
    {
        config(['wallet.ledger_mode' => 'strict']);
        foreach ([['user:5', 10, 'transfer'], ['region:0', 10, 'transfer'], ['region:5', 0, 'transfer'], ['region:5', 10, 'free_money']] as [$account, $delta, $class]) {
            try {
                CoinLedger::recordEntity($account, $delta, $class, 'mint:sale');
                $this->fail("{$account} {$delta} {$class} was accepted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->whereIn('account_ref', ['user:5', 'region:0', 'region:5'])->count());
    }

    public function test_a_deadlock_is_never_swallowed_in_shadow_but_any_other_failure_is(): void
    {
        $u = $this->user();
        $type = fn (\Throwable $e) => new class($e) implements \Modules\Wallet\Enum\CoinLogType {
            private bool $thrown = false;

            public function __construct(private \Throwable $e)
            {
            }

            /** throws once (inside the ledger write); the log line of a swallowed failure asks again and must get an answer */
            public function typeValue(): string
            {
                if (! $this->thrown) {
                    $this->thrown = true;
                    throw $this->e;
                }

                return 'x';
            }

            public function meta(): array
            {
                return ['sub_type' => 'x', 'item_name' => 'x', 'queue_job' => null];
            }

            public function rechargeSource(): ?string
            {
                return null;
            }

            public function title(): string
            {
                return 'x';
            }
        };
        config(['wallet.ledger_mode' => 'shadow']);

        $this->assertNull(CoinLedger::record(new LedgerEntry($u->id, 5, 105, $type(new \RuntimeException('any other failure')))), 'an ordinary failure is logged, the movement goes on');
        foreach ([new \Illuminate\Database\DeadlockException('deadlock'), new \Illuminate\Database\QueryException('mysql', 'insert', [], new \PDOException('Lock wait timeout exceeded', 1205))] as $concurrency) {
            if ($concurrency instanceof \Illuminate\Database\QueryException) {
                $concurrency->errorInfo = [null, 1205, 'Lock wait timeout exceeded'];
            }
            try {
                CoinLedger::record(new LedgerEntry($u->id, 5, 105, $type($concurrency)));
                $this->fail('a concurrency failure was swallowed in shadow');
            } catch (\Throwable $e) {
                $this->assertSame($concurrency, $e);
            }
        }
    }

    public function test_a_deadlock_in_an_entity_write_is_thrown_up_in_shadow_too_and_another_failure_is_not(): void
    {
        config(['wallet.ledger_mode' => 'shadow']);
        $fail = function (\Throwable $e) {
            \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\QueryExecuted::class, function ($query) use ($e) {
                if (str_contains($query->sql, CoinLedger::TABLE)) {
                    throw $e;
                }
            });
        };

        $fail(new \RuntimeException('an ordinary failure'));
        $this->assertNull(CoinLedger::recordEntity('region:91', -5, 'transfer', 'country:92', 95), 'an ordinary failure is logged, the movement goes on');

        \Illuminate\Support\Facades\Event::forget(\Illuminate\Database\Events\QueryExecuted::class);
        $deadlock = new \Illuminate\Database\DeadlockException('deadlock');
        $fail($deadlock);
        try {
            CoinLedger::recordEntity('region:91', -5, 'transfer', 'country:92', 95);
            $this->fail('a deadlock in an entity write was swallowed in shadow');
        } catch (\Throwable $e) {
            $this->assertSame($deadlock, $e);
        } finally {
            \Illuminate\Support\Facades\Event::forget(\Illuminate\Database\Events\QueryExecuted::class);
        }
    }

    public function test_the_new_migrations_drop_nothing_and_are_not_legacy_migrations(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
        $legacy = $manifest['slots']['data']['legacy_migrations'] ?? [];
        foreach (glob(base_path('Modules/Wallet/Database/Migrations/2026_11_12_*.php')) as $file) {
            $this->assertNull(\App\Features\MigrationScanner::destructive(\App\Features\MigrationScanner::upSource((string) file_get_contents($file))), basename($file));
            $this->assertNotContains(basename($file, '.php'), $legacy, basename($file) . ' is a new migration of the feature, not one that moved in from the base');
        }
    }

    public function test_an_entity_key_replays_the_first_movement_and_a_changed_movement_under_it_is_refused(): void
    {
        $key = 'entity-key-' . uniqid();

        $first = CoinLedger::recordEntity('region:77', -500, 'transfer', 'country:78', 9500, 'sale', null, null, 3, $key);
        $again = CoinLedger::recordEntity('region:77', -500, 'transfer', 'country:78', 9500, 'sale', null, null, 3, $key);

        $this->assertNotNull($first);
        $this->assertSame($first, $again, 'a repeat answers the first operation');
        $this->assertSame(2, DB::table(CoinLedger::TABLE)->where('txn_id', $first)->count());
        $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('account_ref', 'region:77')->where('idempotency_key', $key)->count());
        config(['wallet.ledger_mode' => 'strict']);
        $this->expectException(\InvalidArgumentException::class);
        CoinLedger::recordEntity('region:77', -600, 'transfer', 'country:78', 9400, 'sale', null, null, 3, $key);
    }

    public function test_the_ledger_refuses_an_update_and_a_delete(): void
    {
        $u = $this->user();
        CoinCredit::credit($u, 1, UserCoinLogType::DAILY_GIFT);
        $id = DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->value('id');

        foreach ([
            fn () => DB::table(CoinLedger::TABLE)->where('id', $id)->update(['amount' => 999]),
            fn () => DB::table(CoinLedger::TABLE)->where('id', $id)->delete(),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('the ledger accepted a change');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('45000', (string) $e->getCode() . $e->getMessage());
            }
        }
        $this->assertSame(1, (int) DB::table(CoinLedger::TABLE)->where('id', $id)->value('amount'));
    }

    public function test_created_at_has_no_on_update_and_the_three_unique_indexes_exist(): void
    {
        $create = (array) DB::selectOne('SHOW CREATE TABLE ' . CoinLedger::TABLE);
        $sql = (string) end($create);
        $this->assertStringNotContainsStringIgnoringCase('on update', $sql);
        foreach (['f_wallet__coin_ledger_txn_leg_unique', 'f_wallet__coin_ledger_user_key_unique', 'f_wallet__coin_ledger_legacy_unique'] as $index) {
            $this->assertStringContainsString($index, $sql);
        }
    }

    public function test_a_class_outside_the_closed_list_is_refused_in_strict_mode_and_logged_in_shadow(): void
    {
        $u = $this->user();
        $entry = new LedgerEntry($u->id, 5, 105, UserCoinLogType::DAILY_GIFT, null, null, 'free_money');

        config(['wallet.ledger_mode' => 'strict']);
        try {
            CoinLedger::record($entry);
            $this->fail('a class outside the list was accepted');
        } catch (\InvalidArgumentException) {
            $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->count());
        }

        config(['wallet.ledger_mode' => 'shadow']);
        $this->assertNull(CoinLedger::record($entry));
        config(['wallet.ledger_mode' => 'off']);
        $this->assertNull(CoinLedger::record(new LedgerEntry($u->id, 5, 105, UserCoinLogType::DAILY_GIFT)));
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->count());
    }

    public function test_a_shadow_failure_never_stops_the_movement(): void
    {
        $u = $this->user(100);
        DB::table(CoinLedger::TABLE)->insert([
            'txn_id' => 'X' . str_repeat('0', 25), 'leg_no' => 1, 'unit' => 'coin', 'account_kind' => 'user', 'user_id' => $u->id, 'amount' => 1,
            'class' => 'mint_free', 'feature' => 'wallet', 'reason' => 'seed', 'counterparty_kind' => 'mint', 'idempotency_key' => 'prize:ledger-clash',
        ]);

        CoinCredit::credit($u, 10, UserCoinLogType::ADMIN_REWARD, null, 'prize:ledger-clash');

        $this->assertSame(110, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'), 'the ledger clash was swallowed, the credit landed');
    }

    public function test_every_case_of_the_wallet_enum_has_a_row_in_the_class_table_and_only_closed_classes(): void
    {
        $this->assertSame([], CoinLedgerClasses::ownTypesMissing());
        foreach (CoinLedgerClasses::table() as $type => [$feature, $credit, $debit]) {
            foreach ([$credit, $debit] as $side) {
                if ($side !== null) {
                    $this->assertContains($side[0], CoinLedgerClasses::COIN_CLASSES, "{$type} has a class outside the closed list");
                }
            }
        }
    }

    public function test_cp_tells_a_reward_from_a_refund_by_its_item_name(): void
    {
        $type = UserCoinLogType::CP;

        $this->assertSame('mint_free', CoinLedgerClasses::classify($type, 5, 'cps')['class']);
        $this->assertSame('burn_adjust', CoinLedgerClasses::classify($type, 5, null)['class']);
        $this->assertSame('burn_adjust', CoinLedgerClasses::classify($type, 5, 'CpService::assignCoins')['class'], 'only the item name cps is a reward');
        $this->assertSame('burn_adjust', CoinLedgerClasses::classify($type, 5, 'CPS')['class']);
        $this->assertSame('burn_final', CoinLedgerClasses::classify($type, -5, null)['class']);
    }

    public function test_a_feature_that_declares_its_class_in_the_slot_of_its_reason_is_classified_by_it(): void
    {
        $type = new \Modules\Wallet\Support\RegisteredCoinLogType('qa_slot_type', 'qa', 'qa', null);
        $this->assertArrayNotHasKey('qa_slot_type', CoinLedgerClasses::table(), 'the wallet table holds no row that would cover the feature');
        $this->assertSame('unclassified', CoinLedgerClasses::classify($type, 5)['class'], 'no class anywhere: the marked gap, never a guess');

        \App\Admin\Support\PanelSlots::register('wallet.credit_reason', 'qa-slot', 'qa_feature', ['type' => 'qa_slot_type', 'class' => 'mint_free', 'counterparty' => 'mint:reward']);
        \App\Admin\Support\PanelSlots::register('wallet.charge_reason', 'qa-slot-charge', 'qa_feature', ['type' => 'qa_slot_type_spend', 'class' => 'burn_final', 'counterparty' => 'feature:qa_feature']);
        try {
            $this->assertSame(['feature' => 'qa_slot_type', 'class' => 'mint_free', 'counterparty' => 'mint:reward'], CoinLedgerClasses::classify($type, 5));
            $spend = new \Modules\Wallet\Support\RegisteredCoinLogType('qa_slot_type_spend', 'qa', 'qa', null);
            $this->assertSame('burn_final', CoinLedgerClasses::classify($spend, -5)['class']);

            \App\Admin\Support\PanelSlots::register('wallet.credit_reason', 'qa-slot', 'qa_feature', ['type' => 'qa_slot_type', 'class' => 'free_money']);
            $this->assertSame('unclassified', CoinLedgerClasses::classify($type, 5)['class'], 'a class outside the closed list in a slot is not taken');
        } finally {
            \App\Admin\Support\PanelSlots::forget('wallet.credit_reason', 'qa-slot');
            \App\Admin\Support\PanelSlots::forget('wallet.charge_reason', 'qa-slot-charge');
        }
    }

    public function test_a_class_in_a_slot_beats_the_row_of_the_wallet_for_the_same_type(): void
    {
        $vip = UserCoinLogType::VIP;
        $this->assertSame('burn_final', CoinLedgerClasses::classify($vip, -5)['class'], 'the wallet default');

        \App\Admin\Support\PanelSlots::register('wallet.charge_reason', 'qa-vip', 'qa_feature', ['type' => 'vip', 'class' => 'burn_partner', 'counterparty' => 'feature:qa_feature']);
        try {
            $this->assertSame(['feature' => 'vip', 'class' => 'burn_partner', 'counterparty' => 'feature:qa_feature'], CoinLedgerClasses::classify($vip, -5), 'the feature declaration wins');
            $this->assertSame('burn_adjust', CoinLedgerClasses::classify($vip, 5)['class'], 'a slot of the other direction is not taken (the refund keeps the wallet row)');
        } finally {
            \App\Admin\Support\PanelSlots::forget('wallet.charge_reason', 'qa-vip');
        }
    }

    public function test_a_direction_the_table_does_not_know_is_unclassified_not_guessed(): void
    {
        // on purpose: a refund of a charge goes through CoinReclaim (a spend type), so the negative of a recharge type has no class
        $this->assertSame('unclassified', CoinLedgerClasses::classify(UserCoinLogType::ADMIN_CHARGES, -5)['class']);
        $this->assertSame('unclassified', CoinLedgerClasses::classify(UserCoinLogType::RETURN_CHAGE, 5)['class']);
    }
}
