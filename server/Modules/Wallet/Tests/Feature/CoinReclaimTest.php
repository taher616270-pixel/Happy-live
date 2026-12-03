<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Enum\UserCoinLogType;
use App\Models\User;
use Modules\Wallet\Services\Ledger\CoinReclaim;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * W of the UserCommon inventory (#1229): the event reclaim moved to CoinReclaim, unchanged.
 * The guards are: one conditional UPDATE (the balance check rides in the WHERE), the ledger "before" taken from the
 * statement's own delta, the caller's model brought in line.
 */
class CoinReclaimTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_takes_the_coins_writes_the_reversal_line_and_syncs_the_model(): void
    {
        $user = User::factory()->create(['coin_balance' => 1000]);
        $stale = User::find($user->id);
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 900]); // spent 100 after the model was loaded

        $this->assertTrue(CoinReclaim::reclaim($stale, 300, UserCoinLogType::WEEKLY_STAR));

        $this->assertSame(600, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'taken from the balance as it IS, not from the stale 1000');
        $this->assertSame(600, (int) $stale->coin_balance);
        $this->assertFalse($stale->isDirty('coin_balance'), 'a later save() must not write the old value back');
        $line = DB::table('user_coin_logs')->where('user_id', $user->id)->latest('id')->first();
        $this->assertEquals(-300, $line->amount);
        $this->assertEquals(900, $line->amount_before);
    }

    public function test_a_balance_that_does_not_cover_it_takes_nothing_and_logs_nothing(): void
    {
        $user = User::factory()->create(['coin_balance' => 50]);

        $this->assertFalse(CoinReclaim::reclaim($user, 51, UserCoinLogType::WEEKLY_STAR));

        $this->assertSame(50, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count());
    }

    public function test_less_than_one_coin_is_a_no_op_that_succeeds(): void
    {
        $user = User::factory()->create(['coin_balance' => 50]);

        $this->assertTrue(CoinReclaim::reclaim($user, 0, UserCoinLogType::WEEKLY_STAR));
        $this->assertSame(50, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
    }
}
