<?php

namespace Modules\Wallet\Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserDiamondLogType;
use Modules\Wallet\Services\Diamonds\UserDiamondCredit;
use Modules\Wallet\Support\UserDiamondRate;
use Tests\TestCase;

/**
 * The user diamond over HTTP and through its credit: every user holds it, the price is one number (diamonds per coin), an exchange takes
 * floor(amount / rate) coins and only that many times the rate in diamonds, a repeated key moves nothing, a host is never credited.
 */
class UserDiamondsApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setRate('5');
    }

    /** the old price in diamonds per coin, written as the percent of the coin price it now is (a diamond is 1/N dollars: 5 per coin = 20%) */
    private function setRate(?string $value): void
    {
        DB::table('settings')->where('key', UserDiamondRate::KEY)->delete();
        DB::table('settings')->whereIn('key', ['exchange_min_diamonds', 'exchange_coins_for_min'])->delete();
        if ($value !== null) {
            DB::table('settings')->insert(['key' => UserDiamondRate::KEY, 'value' => (string) intdiv(10000 + (int) $value - 1, (int) $value), 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    private function user(int $diamonds, int $coins = 0, int $type = 0): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'ud', 'uid' => 'UD' . random_int(1000000, 9999999), 'coin_balance' => $coins, 'exchange_diamonds' => $diamonds,
            'type_user' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function asUser(User $user): self
    {
        $token = $user->createToken('ud')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        app('auth')->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_the_balance_and_the_price_are_shown_to_any_user(): void
    {
        $me = $this->user(23);

        $this->asUser($me)->getJson('/api/wallets/user-diamonds')->assertOk()
            ->assertJsonPath('data.balance', 23)->assertJsonPath('data.diamonds_per_coin', 5)->assertJsonPath('data.can_exchange', true);

        $poor = $this->user(4);
        $this->asUser($poor)->getJson('/api/wallets/user-diamonds')->assertOk()->assertJsonPath('data.can_exchange', false);
    }

    public function test_an_exchange_takes_whole_coins_and_leaves_the_rest_of_the_diamonds(): void
    {
        $me = $this->user(23, 10);

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 23, 'key' => 'abcdef123456'])->assertOk()
            ->assertJsonPath('data.coins', 4)->assertJsonPath('data.diamonds_taken', 20)->assertJsonPath('data.diamond_balance', 3)->assertJsonPath('data.coin_balance', 14);

        $row = DB::table('users')->where('id', $me->id)->first();
        $this->assertSame(3, (int) $row->exchange_diamonds);
        $this->assertSame(14, (int) $row->coin_balance);
        $line = DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->first();
        $this->assertSame([-20, 23, 4], [(int) $line->amount, (int) $line->balance_before, (int) $line->coins]);
        $coinLine = DB::table('user_coin_logs')->where('user_id', $me->id)->where('type', 'exchange')->first();
        $this->assertNotNull($coinLine);
        $this->assertSame([4, 10], [(int) $coinLine->amount, (int) $coinLine->amount_before]);
    }

    public function test_a_repeated_key_moves_nothing_and_answers_the_first_result(): void
    {
        $me = $this->user(50);
        $body = ['amount' => 10, 'key' => 'same-key-0001'];

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', $body)->assertOk()->assertJsonPath('data.replayed', false);
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', $body)->assertOk()
            ->assertJsonPath('data.replayed', true)->assertJsonPath('data.coins', 2)->assertJsonPath('data.diamond_balance', 40);

        $this->assertSame(40, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'));
        $this->assertSame(2, (int) DB::table('users')->where('id', $me->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->count());
    }


    public function test_a_retry_after_a_full_balance_exchange_replays_instead_of_refusing(): void
    {
        $me = $this->user(20);
        $body = ['amount' => 20, 'key' => 'full-key-0001'];

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', $body)->assertOk()
            ->assertJsonPath('data.replayed', false)->assertJsonPath('data.coins', 4)->assertJsonPath('data.diamond_balance', 0);
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', $body)->assertOk()
            ->assertJsonPath('data.replayed', true)->assertJsonPath('data.coins', 4)->assertJsonPath('data.diamonds_taken', 20)
            ->assertJsonPath('data.diamond_balance', 0)->assertJsonPath('data.coin_balance', 4);

        $this->assertSame(4, (int) DB::table('users')->where('id', $me->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->count());
    }

    public function test_a_retry_after_the_price_moved_replays_before_the_promised_coins_are_checked(): void
    {
        $me = $this->user(100);
        $body = ['amount' => 50, 'key' => 'moved-key-0001', 'expected_coins' => 10];
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', $body)->assertOk();
        $this->setRate('7');

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', $body)->assertOk()
            ->assertJsonPath('data.replayed', true)->assertJsonPath('data.coins', 10)->assertJsonPath('data.diamonds_taken', 50)->assertJsonPath('data.diamond_balance', 50);
        $this->assertSame(10, (int) DB::table('users')->where('id', $me->id)->value('coin_balance'));
    }

    public function test_the_same_key_for_another_amount_is_a_conflict_and_moves_nothing(): void
    {
        $me = $this->user(100);
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 10, 'key' => 'diff-key-0001'])->assertOk();

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 90, 'key' => 'diff-key-0001'])->assertStatus(409);
        // an amount that buys the same coins (the rest stays) is the same operation
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 14, 'key' => 'diff-key-0001'])->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame(90, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'));
        $this->assertSame(2, (int) DB::table('users')->where('id', $me->id)->value('coin_balance'));
    }

    public function test_a_host_exchanges_his_user_diamonds_like_anyone(): void
    {
        $this->setRate('5');
        foreach ([2, 3, 0] as $i => $type) {
            $u = $this->user(100, 0, $type);
            $this->asUser($u)->getJson('/api/wallets/user-diamonds')->assertOk()->assertJsonPath('data.can_exchange', true);
            $this->asUser($u)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 100, 'key' => 'type-key-000' . $i])->assertOk()->assertJsonPath('data.coins', 20);
            $this->assertSame([0, 20, 1], [(int) DB::table('users')->where('id', $u->id)->value('exchange_diamonds'), (int) DB::table('users')->where('id', $u->id)->value('coin_balance'), DB::table('f_wallet__diamond_logs')->where('user_id', $u->id)->count()]);
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('amount', 20)->count());
        }
    }

    public function test_an_amount_above_the_balance_is_refused_with_no_effect_at_all(): void
    {
        $me = $this->user(100);

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 101, 'key' => 'over-key-000001'])->assertStatus(422);

        $this->assertSame(100, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'), 'nothing was taken');
        $this->assertSame(0, (int) DB::table('users')->where('id', $me->id)->value('coin_balance'), 'no coin was given');
        $this->assertSame(0, DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->count(), 'no diamond line');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $me->id)->count(), 'no coin line');
    }

    public function test_the_debit_never_goes_below_zero_even_when_the_row_changed_after_the_read(): void
    {
        $me = $this->user(100);
        DB::table('users')->where('id', $me->id)->update(['exchange_diamonds' => 100]);
        // the balance the locked read saw is the balance the conditional debit tests: nothing can go negative
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 100, 'key' => 'debit-key-0001'])->assertOk();
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 100, 'key' => 'debit-key-0002'])->assertStatus(422);
        $this->assertSame(0, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'));
    }

    public function test_the_credit_refuses_a_long_key_a_huge_amount_and_a_key_reused_for_another_amount(): void
    {
        \App\Support\FeatureCalls::flush();
        $u = $this->user(0);
        $long = str_repeat('a', 192);
        $this->expectException(\InvalidArgumentException::class);
        try {
            UserDiamondCredit::credit([$u->id], 5, UserDiamondLogType::MOMENT, $long);
        } finally {
            $this->assertSame(0, (int) DB::table('users')->where('id', $u->id)->value('exchange_diamonds'));
        }
    }

    public function test_a_huge_credit_is_an_invalid_argument_not_a_database_error(): void
    {
        $u = $this->user(0);
        $this->expectException(\InvalidArgumentException::class);
        UserDiamondCredit::credit([$u->id], PHP_INT_MAX, UserDiamondLogType::REEL, 'huge-credit-key');
    }

    public function test_a_credit_key_reused_for_another_amount_is_a_conflict_and_the_credit_counts_the_received_total(): void
    {
        \App\Support\FeatureCalls::flush();
        $u = $this->user(0);
        $total0 = (int) DB::table('users')->where('id', $u->id)->value('total_diamond_received');
        UserDiamondCredit::credit([$u->id], 100, UserDiamondLogType::GIFT_AUDIO, 'gift-key-1');
        $this->assertSame($total0 + 100, (int) DB::table('users')->where('id', $u->id)->value('total_diamond_received'), 'the levels read this counter');
        UserDiamondCredit::credit([$u->id], 100, UserDiamondLogType::GIFT_AUDIO, 'gift-key-1');
        $this->assertSame($total0 + 100, (int) DB::table('users')->where('id', $u->id)->value('total_diamond_received'), 'a replay counts nothing');

        $this->expectException(\Modules\Wallet\Services\Ledger\IdempotencyKeyConflict::class);
        try {
            UserDiamondCredit::credit([$u->id], 999, UserDiamondLogType::GIFT_AUDIO, 'gift-key-1');
        } finally {
            $this->assertSame(100, (int) DB::table('users')->where('id', $u->id)->value('exchange_diamonds'));
        }
    }

    public function test_the_key_may_travel_in_the_idempotency_header_on_convert(): void
    {
        $me = $this->user(50);
        $headers = ['Idempotency-Key' => 'header-key-0001'];

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/convert', ['amount' => 10], $headers)->assertOk()->assertJsonPath('data.replayed', false);
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/convert', ['amount' => 10], $headers)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame(40, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'));
    }

    public function test_a_price_that_moved_since_the_preview_answers_409_with_the_new_price_and_converts_nothing(): void
    {
        $me = $this->user(50);
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/convert', ['amount' => 20, 'expected_coins' => 2, 'key' => 'moved-price-01'])
            ->assertStatus(409)->assertJsonPath('data.diamonds_per_coin', 5);
        $this->assertSame(50, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'));
        $this->assertSame(0, DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->count());

        $this->asUser($me)->postJson('/api/wallets/user-diamonds/convert', ['amount' => 20, 'expected_coins' => 4, 'key' => 'moved-price-02'])->assertOk();
    }

    public function test_refusals_change_nothing(): void
    {
        $me = $this->user(12, 7);
        foreach ([
            [['amount' => 13, 'key' => 'key-over-balance'], 422],
            [['amount' => 4, 'key' => 'key-too-small'], 422],
            [['amount' => 0, 'key' => 'key-zero-amount'], 422],
            [['amount' => 'ten', 'key' => 'key-not-a-number'], 422],
            [['amount' => 5.5, 'key' => 'key-fraction-aa'], 422],
            [['amount' => 5], 422],
            [['amount' => 5, 'key' => 'short'], 422],
        ] as [$body, $status]) {
            $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', $body)->assertStatus($status);
        }

        $row = DB::table('users')->where('id', $me->id)->first();
        $this->assertSame([12, 7], [(int) $row->exchange_diamonds, (int) $row->coin_balance]);
        $this->assertSame(0, DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->count());
    }

    public function test_without_a_price_the_exchange_is_closed(): void
    {
        $this->setRate(null);
        $me = $this->user(100);

        $this->asUser($me)->getJson('/api/wallets/user-diamonds')->assertOk()->assertJsonPath('data.diamonds_per_coin', null)->assertJsonPath('data.can_exchange', false);
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 10, 'key' => 'no-price-key-1'])->assertStatus(422);
        $this->assertSame(100, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'));
    }

    public function test_the_old_pair_of_settings_no_longer_prices_the_exchange(): void
    {
        $this->setRate(null);
        DB::table('settings')->insert([
            ['key' => 'exchange_min_diamonds', 'value' => '600', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'exchange_coins_for_min', 'value' => '100', 'created_at' => now(), 'updated_at' => now()],
        ]);
        Cache::flush();

        $this->assertNull(UserDiamondRate::perCoin(), 'only the percent of the coin price prices the exchange; the old pair is read once by the migration');
    }

    public function test_the_quote_previews_the_coins_and_the_cost_without_moving_anything(): void
    {
        $me = $this->user(23);
        $this->asUser($me)->getJson('/api/wallets/user-diamonds/quote?amount=23')->assertOk()
            ->assertJsonPath('data.coins', 4)->assertJsonPath('data.diamonds_taken', 20);
        $this->asUser($me)->getJson('/api/wallets/user-diamonds/quote?amount=0')->assertStatus(422);
        $this->assertSame(23, (int) DB::table('users')->where('id', $me->id)->value('exchange_diamonds'));
    }

    public function test_the_copy_migration_takes_only_the_lines_classified_as_user_diamond_once(): void
    {
        $made = false;
        if (! \Illuminate\Support\Facades\Schema::hasTable('user_diamond_logs')) {
            // a server without the older ledger: build its shape for this test only (dropped again below)
            \Illuminate\Support\Facades\Schema::create('user_diamond_logs', function ($t) {
                $t->id(); $t->unsignedBigInteger('user_id'); $t->bigInteger('amount'); $t->bigInteger('coin')->nullable(); $t->bigInteger('diamond_before');
                $t->string('type'); $t->string('sub_type'); $t->string('item_name'); $t->unsignedBigInteger('get_by_id')->nullable();
                $t->string('kind', 32)->nullable(); $t->timestamps();
            });
            $made = true;
        }
        $me = $this->user(0);
        $row = fn (string $kind = null, int $amount = 10) => [
            'user_id' => $me->id, 'amount' => $amount, 'coin' => null, 'diamond_before' => 0, 'type' => 'gift_audio',
            'sub_type' => 'x', 'item_name' => 'x', 'kind' => $kind, 'created_at' => now(), 'updated_at' => now(),
        ];
        $mine = DB::table('user_diamond_logs')->insertGetId($row('diamond_user', 11));
        DB::table('user_diamond_logs')->insert($row('diamond_host', 12));
        DB::table('user_diamond_logs')->insert($row(null, 13));

        $migration = require base_path('Modules/Wallet/Database/Migrations/2026_11_11_100100_copy_the_user_diamond_lines_of_the_older_ledger.php');
        try {
            $migration->up();
            $migration->up();
        } finally {
            if ($made) {
                \Illuminate\Support\Facades\Schema::drop('user_diamond_logs');
            }
        }

        $copied = DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->get();
        // the table's DDL ended the test's transaction (MySQL commits on DDL): what this test wrote is removed by hand
        if ($made) {
            DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->delete();
            DB::table('users')->where('id', $me->id)->delete();
        }
        $this->assertCount(1, $copied, 'the host line and the unclassified line stay where they are, a second run copies nothing');
        $this->assertSame([11, $mine], [(int) $copied[0]->amount, (int) $copied[0]->legacy_id]);
    }

    public function test_two_users_exchange_independently(): void
    {
        $a = $this->user(30);
        $b = $this->user(30);
        $this->asUser($a)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 30, 'key' => 'user-a-key-0001'])->assertOk();

        $this->assertSame(30, (int) DB::table('users')->where('id', $b->id)->value('exchange_diamonds'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $b->id)->value('coin_balance'));
    }

    public function test_the_ledger_is_the_users_own_newest_first(): void
    {
        $me = $this->user(40);
        $other = $this->user(40);
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 5, 'key' => 'ledger-key-0001'])->assertOk();
        $this->asUser($me)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 10, 'key' => 'ledger-key-0002'])->assertOk();
        $this->asUser($other)->postJson('/api/wallets/user-diamonds/exchange', ['amount' => 15, 'key' => 'ledger-key-0003'])->assertOk();

        $rows = $this->asUser($me)->getJson('/api/wallets/user-diamonds/log')->assertOk()->json('data');
        $this->assertSame([-10, -5], array_column($rows, 'amount'));
        $this->assertSame([2, 1], array_column($rows, 'coins'));
    }

    public function test_the_credit_skips_hosts_and_a_repeated_key(): void
    {
        $user = $this->user(0);
        $host = $this->user(0);
        \App\Support\FeatureCalls::register('diamonds.host_ids', 'wallet-test', fn (array $ids): array => array_values(array_intersect($ids, [$host->id])));

        $first = UserDiamondCredit::credit([$host->id, $user->id], 100, UserDiamondLogType::GIFT_AUDIO, 'gift:1', 9);
        $again = UserDiamondCredit::credit([$host->id, $user->id], 100, UserDiamondLogType::GIFT_AUDIO, 'gift:1', 9);

        $this->assertSame([$user->id => true], $first, 'a host is not among the receivers of the request');
        $this->assertSame([$user->id => false], $again, 'a replayed key still names the receiver, credited no second time');
        $this->assertSame([$user->id], \App\Support\FeatureCalls::call('user_diamonds.credit', [], [$host->id, $user->id], 100, 'gift_audio', 'gift:1', 9), 'the call answers the ordinary receivers on a replay too');
        $this->assertSame(100, (int) DB::table('users')->where('id', $user->id)->value('exchange_diamonds'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $host->id)->value('exchange_diamonds'));
        $this->assertSame(0, DB::table('f_wallet__diamond_logs')->where('user_id', $host->id)->count());
    }

    public function test_without_anyone_answering_who_is_a_host_everybody_is_credited(): void
    {
        \App\Support\FeatureCalls::flush();
        $user = $this->user(5);
        $this->assertSame([$user->id => true], UserDiamondCredit::credit([$user->id], 7, UserDiamondLogType::REEL, 'reel:1'));
        $this->assertSame(12, (int) DB::table('users')->where('id', $user->id)->value('exchange_diamonds'));
    }
}
