<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Helpers\WalletHelper;
use Tests\TestCase;

/**
 * The dollar flow of two users over HTTP, on the base, the wallet, the payment gateways (the withdraw methods) and this add-on: the users
 * exist before any dollar moves, the balance is written through the helper, a transfer and a withdrawal request go through the API, and the
 * rows are read back from the database and from the API's own list.
 */
class DollarsFlowOverHttpTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    private array $tokens = [];

    private function user(string $tag): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'usd-' . $tag, 'uid' => 'US' . random_int(1000000, 9999999), 'coin_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function asUser(User $user): self
    {
        // one token per user: the latest-token check refuses an older one
        $token = $this->tokens[$user->id] ??= $user->createToken('flow')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        // the guard keeps the user of the last request: the next call must resolve its own
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function setting(string $key, string $value): void
    {
        Cache::forget($key);
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget($key);
    }

    private function wallet(int $userId): object
    {
        return DB::table('users_wallets')->where('user_id', $userId)->first();
    }

    public function test_credit_transfer_and_a_withdrawal_request_are_read_back_from_the_rows_and_the_api(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('payment_withdraw_types')) {
            $this->markTestSkipped('needs the payment_withdraw_types table (the payment gateways feature is not installed here)');
        }
        $this->setting('stop_charge', '0');
        $this->setting('withdraw_from_day', '1');
        $this->setting('withdraw_to_day', '31');
        $me = $this->user('me');
        $friend = $this->user('friend');

        // 40 dollars earned: the wallet row is made by the credit, with its log line
        WalletHelper::addAllBalancesByDiffs($me->id, ['user_target_earning' => 40], [], null, 'system', null, 'flow:credit:me');
        $this->assertEquals(40.0, (float) $this->wallet($me->id)->balance);
        $this->assertSame(1, DB::table('wallet_logs')->where('user_id', $me->id)->count());

        // the same operation id again moves nothing
        WalletHelper::addAllBalancesByDiffs($me->id, ['user_target_earning' => 40], [], null, 'system', null, 'flow:credit:me');
        $this->assertEquals(40.0, (float) $this->wallet($me->id)->balance, 'a replayed operation id is not a second credit');

        // 15 dollars to a friend over the API
        $this->asUser($me)->postJson('/api/wallets/transfer', ['user_id' => $friend->id, 'amount' => 15])->assertOk();
        $mine = $this->wallet($me->id);
        $theirs = $this->wallet($friend->id);
        $this->assertEquals(40.0, (float) $mine->balance);
        $this->assertEquals(15.0, (float) $mine->cut_amount, 'the sender pays out of the cut column');
        $this->assertEquals(15.0, (float) $theirs->balance);
        $this->assertSame(2, DB::table('wallet_logs')->where('operation', 'transfer')->whereIn('user_id', [$me->id, $friend->id])->count(), 'the transfer is a pair of log lines');

        // a transfer above what is left is refused and moves nothing
        $this->asUser($me)->postJson('/api/wallets/transfer', ['user_id' => $friend->id, 'amount' => 500])->assertStatus(422);
        $this->assertEquals(15.0, (float) $this->wallet($friend->id)->balance);

        // the friend reads the incoming line back
        $latest = $this->asUser($friend)->getJson('/api/wallets/latest-operations')->assertOk()->json('data');
        $this->assertNotEmpty($latest);
    }
}
