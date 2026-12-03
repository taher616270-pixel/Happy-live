<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Tests\Support\NewGiftFlag;
use App\Models\User;
use Modules\Wallet\Support\CoinBalance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #658: CoinBalance is the atomic part under CoinCredit and the callers that write their own line; these tests point at it
 * directly (CoinCreditTest reaches it through CoinCredit only): balance, new_gift, the three caches, the model sync, and
 * the two refusals of increase().
 */
class CoinBalanceTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId($attrs + [
            'name' => 'i658-' . ++$this->seq, 'uid' => 'C658' . random_int(100000, 999999) . $this->seq, 'coin_balance' => 100, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::withoutGlobalScopes()->findOrFail($id);
    }

    public function test_add_returns_the_balance_and_writes_it_with_new_gift(): void
    {
        NewGiftFlag::skipUnlessThere($this);
        $u = $this->user();

        $this->assertEquals(125, CoinBalance::add($u, 25));

        $row = DB::table('users')->where('id', $u->id)->first();
        $this->assertEquals(125, $row->coin_balance);
        $this->assertEquals(1, $row->new_gift);
        $this->assertEquals(1, $u->new_gift);
        $this->assertEquals(125, $u->coin_balance);
    }

    public function test_the_model_is_in_line_so_a_later_save_does_not_write_the_old_balance_back(): void
    {
        $u = $this->user();

        CoinBalance::add($u, 25);

        $this->assertArrayNotHasKey('coin_balance', $u->getDirty());
        $this->assertArrayNotHasKey('new_gift', $u->getDirty());
        $u->name = 'renamed-658';
        $u->save();
        $this->assertEquals(125, DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }

    public function test_the_user_caches_are_cleared(): void
    {
        $u = $this->user();
        Cache::put("data_user_{$u->id}", 'stale', 600);

        CoinBalance::add($u, 5);

        $this->assertNull(Cache::get("data_user_{$u->id}"));
    }

    public function test_the_agency_cache_is_cleared_only_for_a_user_with_an_agency(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('agencies')) {
            $this->markTestSkipped('agencies belong to the agencies feature: this check runs where it is installed');
        }
        $agencyId = DB::table('agencies')->insertGetId(['name' => 'QA-658-' . ++$this->seq, 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::put("agency_{$agencyId}_giftlog", 'stale', 600);

        CoinBalance::add($this->user(), 5);
        $this->assertSame('stale', Cache::get("agency_{$agencyId}_giftlog"), 'a user without that agency must not clear its cache');

        CoinBalance::add($this->user(['agency_id' => $agencyId]), 5);
        $this->assertNull(Cache::get("agency_{$agencyId}_giftlog"));
    }

    public function test_a_null_balance_becomes_the_amount(): void
    {
        $u = $this->user(['coin_balance' => null]);

        $this->assertEquals(7, CoinBalance::add($u, 7));
        $this->assertEquals(7, DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }

    public function test_increase_refuses_a_non_positive_amount_and_changes_nothing(): void
    {
        $u = $this->user();

        foreach ([0, -5] as $bad) {
            try {
                CoinBalance::increase($u, $bad);
                $this->fail("increase($bad) did not throw");
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertEquals(100, DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }

    public function test_increase_refuses_a_soft_deleted_user_and_changes_nothing(): void
    {
        $u = $this->user();
        DB::table('users')->where('id', $u->id)->update(['deleted_at' => now()]);

        try {
            CoinBalance::increase($u, 10);
            $this->fail('increase on a deleted user did not throw');
        } catch (\DomainException) {
        }
        $this->assertEquals(100, DB::table('users')->where('id', $u->id)->value('coin_balance'));
    }
}
