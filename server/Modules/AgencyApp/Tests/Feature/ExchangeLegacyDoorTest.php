<?php

namespace Modules\AgencyApp\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\UserDiamondRate;
use Tests\TestCase;

/**
 * The retired exchange uris the published apps still call: they convert through the wallet's user diamond exchange (one price, one
 * ledger, one host rule), the fixed packages are gone, and a number the price does not give is refused, never converted at another.
 */
class ExchangeLegacyDoorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->where('key', UserDiamondRate::KEY)->delete();
        DB::table('settings')->whereIn('key', ['exchange_min_diamonds', 'exchange_coins_for_min', 'exchange_coin_percentage'])->delete();
        DB::table('settings')->insert(['key' => UserDiamondRate::KEY, 'value' => '2000', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    private function user(int $diamonds, int $type = 0): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'lg', 'uid' => 'LG' . random_int(1000000, 9999999), 'coin_balance' => 0, 'exchange_diamonds' => $diamonds,
            'type_user' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function asUser(User $user): self
    {
        $token = $user->createToken('lg')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        app('auth')->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function state(User $u): array
    {
        return [(int) DB::table('users')->where('id', $u->id)->value('exchange_diamonds'), (int) DB::table('users')->where('id', $u->id)->value('coin_balance'), DB::table('f_wallet__diamond_logs')->where('user_id', $u->id)->count()];
    }

    public function test_the_old_make_converts_at_the_wallets_price_into_the_wallets_ledger(): void
    {
        $me = $this->user(100);

        $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 100, 'exchange' => 20])->assertOk()->assertJsonPath('success', true);

        $this->assertSame([0, 20, 1], $this->state($me));
        $line = DB::table('f_wallet__diamond_logs')->where('user_id', $me->id)->first();
        $this->assertSame([-100, 20], [(int) $line->amount, (int) $line->coins]);
    }

    public function test_a_number_the_price_does_not_give_is_refused_and_moves_nothing(): void
    {
        $me = $this->user(100);

        $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 100, 'exchange' => 50])->assertStatus(400);
        $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 3, 'exchange' => 0])->assertStatus(400);
        $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 4, 'exchange' => 1])->assertStatus(400);
        $this->assertSame([100, 0, 0], $this->state($me));
    }

    public function test_a_host_converts_like_anyone_and_a_balance_that_is_too_low_is_refused(): void
    {
        // owner 11-14: the host is a membership of a hosts agency, not a type_user, and any user's own diamonds convert (a host included)
        $host = $this->user(100);
        DB::table('users')->where('id', $host->id)->update(['type_user' => 2]);
        $this->asUser($host)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 100, 'exchange' => 20])->assertOk()->assertJsonPath('success', true);
        $this->assertSame([0, 20, 1], $this->state($host));

        $poor = $this->user(10);
        $this->asUser($poor)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 100, 'exchange' => 20])->assertStatus(400);
        $this->assertSame([10, 0, 0], $this->state($poor));
    }

    public function test_the_settings_answer_carries_the_wallets_price_and_the_packages_are_gone(): void
    {
        $me = $this->user(100);

        $settings = $this->asUser($me)->getJson('/api/wallets/exchange/v2/list')->assertOk()->json('data');
        $this->assertSame([20, 5, 1], [$settings['exchange_coin_percentage'], $settings['exchange_min_diamonds'], $settings['exchange_coins_for_min']]);

        $this->asUser($me)->getJson('/api/wallets/exchange/list?type=0')->assertOk()->assertJsonPath('data', []);
        $this->asUser($me)->postJson('/api/wallets/exchange/make', ['item_id' => 1])->assertStatus(400);
        $this->assertSame([100, 0, 0], $this->state($me));
    }

    public function test_hostile_amounts_on_the_old_door_are_refused_before_any_write(): void
    {
        $me = $this->user(100, 0);
        $hostile = [
            [-300, -60], [-300, 60], [-300, -300], [2.5, 0], ['2.5', 0], ['abc', 20], ['1e3', 200], [1e3, 200], ['0x10', 3], [[5], 1], ['5; DROP TABLE users', 1], [PHP_INT_MAX, 1],
        ];
        foreach ($hostile as $i => [$diamonds, $exchange]) {
            $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => $diamonds, 'exchange' => $exchange]);
            $this->assertSame([100, 0, 0], $this->state($me), 'payload #' . $i . ' ' . json_encode([$diamonds, $exchange]) . ' changed something');
        }
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $me->id)->count());
        // the negative amount in particular is a refusal, never a mint
        $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => -300, 'exchange' => -60])->assertStatus(400);
        $this->assertSame([100, 0, 0], $this->state($me));
    }

    public function test_the_old_door_reads_only_the_diamonds_and_the_coins_and_applies_no_admin_parameter(): void
    {
        $me = $this->user(100);
        $agency = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('agencies') && \Illuminate\Support\Facades\Schema::hasColumn('users', 'agency_id')) {
            $agency = DB::table('agencies')->insertGetId(['name' => 'legacy-door', 'type' => 0, 'is_frozen' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('users')->where('id', $me->id)->update(['agency_id' => $agency]);
        }
        $before = (array) DB::table('users')->where('id', $me->id)->first();

        $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', [
            'diamonds' => 100, 'exchange' => 20, 'is_frozen' => 0, 'charge_agency' => 1, 'type_user' => 2, 'coin_balance' => 999999, 'exchange_diamonds' => 999999, 'user_id' => 1, 'key' => 'x',
        ])->assertOk();

        $after = (array) DB::table('users')->where('id', $me->id)->first();
        $changed = array_keys(array_filter($after, fn ($v, $k) => $k !== 'updated_at' && ($before[$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH));
        sort($changed);
        $this->assertContains('coin_balance', $changed);
        $this->assertSame([100 - 100, 20], [(int) $after['exchange_diamonds'], (int) $after['coin_balance']]);
        $this->assertEqualsCanonicalizing(['coin_balance', 'exchange_diamonds'], array_values(array_diff($changed, ['new_gift', 'last_seen_at', 'online'])), 'the admin-only fields of the body touched the user');
        if ($agency !== null) {
            $this->assertEquals(1, DB::table('agencies')->where('id', $agency)->value('is_frozen'), 'redeeming diamonds must not unfreeze the agency');
            if (\Illuminate\Support\Facades\Schema::hasTable('charge_agencies')) {
                $this->assertSame(0, DB::table('charge_agencies')->where('agency_id', $agency)->count());
            }
        }
    }

    public function test_a_member_of_an_agency_converts_his_own_diamonds_and_the_agency_is_not_touched(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('agencies') || ! \Illuminate\Support\Facades\Schema::hasColumn('users', 'agency_id')) {
            $this->markTestSkipped('no agencies table here');
        }
        $host = $this->user(100);
        $agency = DB::table('agencies')->insertGetId(['name' => 'member-converts', 'type' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $agency]);
        $before = (array) DB::table('agencies')->where('id', $agency)->first();

        $this->asUser($host)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 100, 'exchange' => 20])->assertOk()->assertJsonPath('success', true);

        $this->assertSame([0, 20, 1], $this->state($host));
        $this->assertSame($before, (array) DB::table('agencies')->where('id', $agency)->first(), 'the agency row (its diamonds included) is the same after the member converted his own');
        $this->assertSame($agency, (int) DB::table('users')->where('id', $host->id)->value('agency_id'), 'he is still a member');
    }

    public function test_a_conversion_that_would_pass_the_coin_ceiling_is_422_translated_and_writes_nothing(): void
    {
        $ceiling = 9_000_000_000_000_000;
        $me = $this->user(100);
        DB::table('users')->where('id', $me->id)->update(['coin_balance' => $ceiling - 5]);

        $answer = $this->asUser($me)->postJson('/api/wallets/exchange/v2/make', ['diamonds' => 100, 'exchange' => 20]);

        $answer->assertStatus(422);
        $this->assertSame(__('wallet::wallet.diamond_coin_ceiling'), $answer->json('message'));
        $this->assertNotSame('wallet::wallet.diamond_coin_ceiling', $answer->json('message'), 'the key is translated');
        $this->assertSame([100, $ceiling - 5, 0], $this->state($me), 'diamonds, coins and the diamond ledger are as they were');

        $new = $this->asUser($me)->postJson('/api/wallets/user-diamonds/convert', ['amount' => 100, 'key' => 'ceiling-key-0001']);
        $new->assertStatus(422);
        $this->assertSame(__('wallet::wallet.diamond_coin_ceiling'), $new->json('message'));
        $this->assertSame([100, $ceiling - 5, 0], $this->state($me));
    }
}
