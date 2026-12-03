<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\UserDiamondRate;
use Tests\TestCase;

/**
 * A conversion of diamonds whose coins would take the balance past 9e15 is 422 with a translated message (never a 500), and nothing is written:
 * the diamonds, the coins and the diamond ledger stay, and the key is still free for a later attempt.
 */
class UserDiamondExchangeCoinCeilingTest extends TestCase
{
    use DatabaseTransactions;

    private const CEILING = 9_000_000_000_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->where('key', UserDiamondRate::KEY)->delete();
        DB::table('settings')->insert(['key' => UserDiamondRate::KEY, 'value' => '2000', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    private function user(int $diamonds, int $coins): \App\Models\User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'cc', 'uid' => 'CC' . random_int(1000000, 9999999), 'coin_balance' => $coins, 'exchange_diamonds' => $diamonds,
            'type_user' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return \App\Models\User::findOrFail($id);
    }

    public function test_the_conversion_past_the_ceiling_is_422_translated_and_writes_nothing_and_the_key_stays_free(): void
    {
        $me = $this->user(100, self::CEILING - 5);
        $token = $me->createToken('cc')->plainTextToken;
        Cache::forget('latest_token_id_' . $me->id);
        app('auth')->forgetGuards();

        $answer = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/wallets/user-diamonds/convert', ['amount' => 100, 'key' => 'ceiling-key-0001']);

        $answer->assertStatus(422);
        $this->assertSame(__('wallet::wallet.diamond_coin_ceiling'), $answer->json('message'));
        $this->assertNotSame('wallet::wallet.diamond_coin_ceiling', $answer->json('message'), 'the key is translated');
        $row = DB::table('users')->where('id', $me->id)->first(['exchange_diamonds', 'coin_balance']);
        $this->assertSame([100, self::CEILING - 5], [(int) $row->exchange_diamonds, (int) $row->coin_balance]);
        $this->assertSame(0, DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->count());

        // space for the coins again: the same key converts (it was not spent by the refusal)
        DB::table('users')->where('id', $me->id)->update(['coin_balance' => 0]);
        app('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/wallets/user-diamonds/convert', ['amount' => 100, 'key' => 'ceiling-key-0001'])->assertOk();
        $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->count());
    }
}
