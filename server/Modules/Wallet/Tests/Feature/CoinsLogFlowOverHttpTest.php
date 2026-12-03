<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Tests\TestCase;

/**
 * The whole coin flow of one user over HTTP, on the base and the wallet alone: the users exist before any coin moves, the ledger is
 * written through the one door (credit, spend, a replayed key, a refused spend), and `GET api/coins-log` reads it back in the order,
 * signs and balances the screen draws. Written against the rows, not against the helper's own return values.
 */
class CoinsLogFlowOverHttpTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $tag): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'flow-' . $tag, 'uid' => 'FL' . random_int(1000000, 9999999), 'coin_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function asUser(User $user): self
    {
        $token = $user->createToken('flow')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_credit_spend_replay_and_refusal_are_read_back_newest_first_with_their_signs(): void
    {
        $me = $this->user('me');
        $other = $this->user('other');

        CoinCredit::credit($me, 500, UserCoinLogType::ADMIN_REWARD, 'welcome', 'flow:credit:1');
        CoinCredit::credit($me, 500, UserCoinLogType::ADMIN_REWARD, 'welcome', 'flow:credit:1'); // the same key: no second movement
        DB::transaction(fn () => CoinDebit::charge($me, 120, UserCoinLogType::FAMILY, 'flow:spend:1', 'my family'));
        try {
            DB::transaction(fn () => CoinDebit::charge($me, 9999, UserCoinLogType::FAMILY, 'flow:spend:2', 'too much'));
            $this->fail('a spend above the balance must be refused');
        } catch (NotInfMoneyException) {
        }
        CoinCredit::credit($other, 77, UserCoinLogType::ADMIN_REWARD, 'other', 'flow:credit:other');

        $this->assertSame(380, (int) DB::table('users')->where('id', $me->id)->value('coin_balance'));

        $rows = $this->asUser($me)->getJson('/api/coins-log')->assertOk()->json('data');

        $this->assertCount(2, $rows, 'one credit and one spend: the replay and the refusal wrote nothing');
        $this->assertSame([-120, 500], array_column($rows, 'amount'), 'newest first, the spend negative');
        $this->assertSame([false, true], array_column($rows, 'is_credit'));
        $this->assertEquals([500, 0], array_column($rows, 'amount_before'), 'each line carries the balance before it');
        $this->assertNotContains(77, array_column($rows, 'amount'), "another user's line never shows");
    }

    public function test_the_search_narrows_by_type_or_item_and_the_list_pages_by_fifteen(): void
    {
        $me = $this->user('pager');
        foreach (range(1, 17) as $i) {
            CoinCredit::credit($me, 10, UserCoinLogType::ADMIN_REWARD, 'row-' . $i, 'flow:page:' . $i);
        }

        $client = $this->asUser($me); // one token per user: a second token makes the first stale
        $first = $client->getJson('/api/coins-log')->assertOk();
        $this->assertCount(15, $first->json('data'));

        $second = $client->getJson('/api/coins-log?page=2')->assertOk();
        $this->assertCount(2, $second->json('data'));

        $found = $client->getJson('/api/coins-log?search_key=row-17')->assertOk()->json('data');
        $this->assertCount(1, $found);
        $this->assertSame('row-17', $found[0]['item_name']);
    }

    public function test_an_unsigned_request_reads_nothing(): void
    {
        $this->getJson('/api/coins-log')->assertUnauthorized();
    }
}
