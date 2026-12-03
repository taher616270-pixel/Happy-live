<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Services\Ledger\UsdToCoinLedger;
use Modules\Wallet\Support\DollarPots;
use Tests\TestCase;

/**
 * The kinds of account that hold dollars: the wallet's own (user, agency) and the ones a feature registers with ONE function that locks its pot. A conversion of dollars
 * into coins accepts any kind that has a pot, writes its leg on that account (kind and ref) and locks the pot first, inside its transaction.
 */
class DollarPotsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.ledger_mode' => 'strict']);
        DollarPots::flush();
    }

    protected function tearDown(): void
    {
        DollarPots::flush();
        if ($this->madeAgencyTable) {
            DB::rollBack();
            \Illuminate\Support\Facades\Schema::dropIfExists('agency_wallets');
            DB::beginTransaction();
        }
        parent::tearDown();
    }

    public function test_the_wallets_own_kinds_are_there_and_nobody_may_register_over_them_or_with_a_bad_name(): void
    {
        $this->assertSame(['user', 'agency'], DollarPots::kinds());

        foreach (['user', 'agency', 'burn', 'mint', 'feature', 'entity', 'region', 'country', '', 'Bd', '1x', 'a-b', str_repeat('a', 13)] as $bad) {
            try {
                DollarPots::register($bad, fn (int $id) => true, 'qa');
                $this->fail("registered '$bad'");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        DollarPots::register('partner', fn (int $id) => true, 'qa');
        $this->assertSame(['user', 'agency', 'partner'], DollarPots::kinds());
        $this->assertTrue(DollarPots::has('partner'));
        $this->assertFalse(DollarPots::has('other'));
    }

    public function test_a_registered_pot_is_locked_by_its_own_function_and_only_a_true_answer_is_a_pot(): void
    {
        $asked = [];
        DollarPots::register('partner', function (int $id) use (&$asked) {
            $asked[] = [$id, DB::transactionLevel() > 0];

            return $id === 7;
        }, 'qa');

        $this->assertTrue(DollarPots::lock('partner', 7));
        $this->assertFalse(DollarPots::lock('partner', 8));
        $this->assertFalse(DollarPots::lock('partner', 0), 'an id that is not positive is never asked');
        $this->assertFalse(DollarPots::lock('nobody', 7), 'a kind nobody registered has no pot');
        $this->assertSame([[7, true], [8, true]], $asked);

        DollarPots::register('loose', fn (int $id) => 1, 'qa');
        $this->assertFalse(DollarPots::lock('loose', 1), 'truthy is not true: the function must answer true');
    }

    public function test_the_wallets_own_pots_are_users_wallets_and_agency_wallets(): void
    {
        $user = DB::table('users')->insertGetId(['name' => 'dp-' . uniqid(), 'uid' => 'DP' . random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(DollarPots::lock('user', $user), 'no wallet row, no pot');

        DB::table('users_wallets')->insert(['user_id' => $user, 'balance' => 1, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(DollarPots::lock('user', $user));
    }

    public function test_a_conversion_of_a_registered_kind_is_written_on_that_account_after_its_pot_was_locked(): void
    {
        $order = [];
        DollarPots::register('partner', function (int $id) use (&$order) {
            $order[] = 'lock';

            return true;
        }, 'qa');
        DB::listen(function ($q) use (&$order) {
            if (str_contains($q->sql, CoinLedger::TABLE)) {
                $order[] = 'ledger';
            }
        });
        $ref = 'p' . uniqid();

        $txn = UsdToCoinLedger::record('partner', 4242, '10', 90000, '10000', 9000, 'user', 'partner_sale', $ref);

        $legs = DB::table(CoinLedger::TABLE)->where('txn_id', $txn)->orderBy('leg_no')->get();
        $this->assertSame(['partner', '4242', null], [$legs[0]->account_kind, $legs[0]->account_ref, $legs[0]->user_id]);
        $this->assertSame(0, (int) $legs->sum('amount'));
        $this->assertSame('lock', $order[0], 'the pot is locked before the ledger is read or written');
        $this->assertSame($txn, UsdToCoinLedger::record('partner', 4242, '10', 90000, '10000', 9000, 'user', 'partner_sale', $ref), 'the same reference is the same operation, by account');
        $this->assertSame(3, DB::table(CoinLedger::TABLE)->where('ref_type', 'partner_sale')->where('ref_id', $ref)->count());
        $this->expectException(IdempotencyKeyConflict::class);
        UsdToCoinLedger::record('partner', 4242, '11', 99000, '10000', 9000, 'user', 'partner_sale', $ref);
    }

    public function test_the_same_reference_of_another_account_of_the_kind_is_another_operation(): void
    {
        DollarPots::register('partner', fn (int $id) => true, 'qa');

        $a = UsdToCoinLedger::record('partner', 1, '1', 9000, '10000', 9000, 'self', 'twin', 'same');
        $b = UsdToCoinLedger::record('partner', 2, '1', 9000, '10000', 9000, 'self', 'twin', 'same');

        $this->assertNotSame($a, $b);
    }

    public function test_a_kind_nobody_registered_or_a_pot_that_does_not_exist_refuses_the_conversion(): void
    {
        $before = DB::table(CoinLedger::TABLE)->count();

        try {
            UsdToCoinLedger::record('partner', 1, '1', 9000, '10000', 9000, 'self', 'none', '1');
            $this->fail('a kind nobody registered was accepted');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        DollarPots::register('partner', fn (int $id) => false, 'qa');
        try {
            UsdToCoinLedger::record('partner', 1, '1', 9000, '10000', 9000, 'self', 'none', '2');
            $this->fail('a payer without a pot was accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('no dollar wallet', $e->getMessage());
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
    }

    public function test_a_kind_belongs_to_its_owner_a_second_owner_is_refused_and_the_same_owner_replaces(): void
    {
        DollarPots::register('partner', fn (int $id) => $id === 1, 'qa');

        try {
            DollarPots::register('partner', fn (int $id) => true, 'someone_else');
            $this->fail('another owner took the kind');
        } catch (\LogicException $e) {
            $this->assertStringContainsString("already registered by 'qa'", $e->getMessage());
        }
        $this->assertFalse(DollarPots::lock('partner', 2), 'the first owner\'s function is still the one asked');

        DollarPots::register('partner', fn (int $id) => $id === 2, 'qa');
        $this->assertTrue(DollarPots::lock('partner', 2), 'the same owner again (a provider booting twice) replaces its function');

        foreach (['', '  '] as $owner) {
            try {
                DollarPots::register('other', fn (int $id) => true, $owner);
                $this->fail('a kind without an owner');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_same_reference_of_the_same_account_number_in_two_kinds_is_two_operations(): void
    {
        DollarPots::register('partner', fn (int $id) => true, 'qa');
        DollarPots::register('other', fn (int $id) => true, 'qa');

        $a = UsdToCoinLedger::record('partner', 5, '1', 9000, '10000', 9000, 'self', 'kinds', 'same');
        $b = UsdToCoinLedger::record('other', 5, '1', 9000, '10000', 9000, 'self', 'kinds', 'same');

        $this->assertNotSame($a, $b, 'account 5 of one kind is not account 5 of another');
        $this->assertSame(['partner', 'other'], DB::table(CoinLedger::TABLE)->whereIn('txn_id', [$a, $b])->where('leg_no', 1)->orderBy('id')->pluck('account_kind')->all());
        $this->assertSame($a, UsdToCoinLedger::record('partner', 5, '1', 9000, '10000', 9000, 'self', 'kinds', 'same'), 'the same kind and account again is the same operation');
    }

    public function test_a_reference_that_looks_like_another_kinds_key_cannot_collide_with_it(): void
    {
        // the scenario of the review: the old key without the kind of an agency was 'usd_to_coin:partner:sale:1', the key of partner 5 with type sale and id 1
        if (! \Illuminate\Support\Facades\Schema::hasTable('agency_wallets')) {
            DB::rollBack();
            \Illuminate\Support\Facades\Schema::create('agency_wallets', function ($t) {
                $t->id();
                $t->unsignedBigInteger('agency_id')->unique();
                $t->decimal('balance', 12, 2)->default(0);
                $t->decimal('cut_amount', 12, 2)->default(0);
                $t->decimal('pending_amount', 12, 2)->default(0);
                $t->timestamps();
            });
            DB::beginTransaction();
            $this->madeAgencyTable = true;
        }
        DB::table('agency_wallets')->insert(['agency_id' => 5, 'balance' => 10, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DollarPots::register('partner', fn (int $id) => true, 'qa');

        // the reference takes no ':' now (1.22.19), so the input of the review, ('partner', 'sale:1') of an agency, is refused where it was taken
        config(['wallet.ledger_mode' => 'strict']);
        $before = DB::table(CoinLedger::TABLE)->count();
        try {
            UsdToCoinLedger::record('agency', 5, '1', 9000, '10000', 9000, 'self', 'partner', 'sale:1');
            $this->fail('a reference with a colon was taken');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());

        $agency = UsdToCoinLedger::record('agency', 5, '1', 9000, '10000', 9000, 'self', 'partner', 'sale-1');
        $partner = UsdToCoinLedger::record('partner', 5, '1', 9000, '10000', 9000, 'self', 'sale', '1');
        $this->assertNotSame($agency, $partner);
        $keys = DB::table(CoinLedger::TABLE)->whereIn('txn_id', [$agency, $partner])->where('leg_no', 1)->orderBy('id')->pluck('idempotency_key')->all();
        $this->assertSame(['usd_to_coin:agency:partner:sale-1', 'usd_to_coin:partner:sale:1'], $keys);
        $this->assertSame($agency, UsdToCoinLedger::record('agency', 5, '1', 9000, '10000', 9000, 'self', 'partner', 'sale-1'), 'each is still its own replay');
    }

    public function test_a_reference_type_with_a_colon_is_refused_because_it_would_shift_the_parts_of_the_key(): void
    {
        DollarPots::register('partner', fn (int $id) => true, 'qa');
        $before = DB::table(CoinLedger::TABLE)->count();

        foreach (['a:b', ':a', 'a:', 'A', 'a b', ''] as $type) {
            try {
                UsdToCoinLedger::record('partner', 5, '1', 9000, '10000', 9000, 'self', $type, '1');
                $this->fail("the reference type '{$type}' was accepted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
    }

    private bool $madeAgencyTable = false;
}
