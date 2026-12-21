<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Support\WorldGame;
use Tests\TestCase;

/** What a launch token opens, for whom and for how long, and what the world cannot do with one. */
class WorldLaunchTokenTest extends TestCase
{
    use BuysInTheWorld;

    public function test_a_session_token_cannot_use_the_world_game_id(): void
    {
        $u = $this->player(1000);

        $this->purchase($u, $u->createToken('session')->plainTextToken, 'w-session', 400)->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($u));
    }

    public function test_a_sanctum_token_with_the_world_ability_is_not_a_launch_token(): void
    {
        $u = $this->player(1000);

        $this->purchase($u, $u->createToken('world', ['world'], now()->addMinutes(5))->plainTextToken, 'w-sanctum', 400)->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($u));
    }

    public function test_an_expired_launch_token_is_refused(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);
        $this->expire($token);

        $this->purchase($u, $token, 'w-expired', 400)->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($u));
    }

    public function test_a_launch_token_of_another_player_is_refused(): void
    {
        $u = $this->player(1000);
        $other = $this->player(1000);

        $this->purchase($u, $this->launchToken($other), 'w-other', 400)->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame(1000, $this->balance($other));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_replaced_launch_token_stops_working_at_once(): void
    {
        $u = $this->player(1000);
        $old = $this->launchToken($u);
        $this->purchase($u, $old, 'w-before', 100)->assertJsonPath('errorCode', 0);

        $new = $this->launchToken($u);

        $this->purchase($u, $old, 'w-after', 100)->assertJsonPath('errorCode', 10003);
        $this->purchase($u, $new, 'w-after-new', 100)->assertJsonPath('errorCode', 0);
        $this->assertSame(800, $this->balance($u));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_removed_launch_token_is_not_kept_alive_by_a_cache(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);
        $this->purchase($u, $token, 'w-live', 100)->assertJsonPath('errorCode', 0);

        DB::table('f_games_utd__world_launch_tokens')->where('user_id', $u->id)->delete();

        $this->purchase($u, $token, 'w-gone', 100)->assertJsonPath('errorCode', 10003);
        $this->assertSame(900, $this->balance($u));
    }

    public function test_a_launch_token_does_not_open_a_normal_game(): void
    {
        $u = $this->player(1000);

        $this->purchase($u, $this->launchToken($u), 'w-game', 100, '101')->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($u));
    }

    public function test_the_world_game_id_is_matched_exactly_so_a_capitalised_one_is_an_ordinary_game(): void
    {
        $this->assertFalse(WorldGame::is('UTD_WORLD'));
        $this->assertFalse(WorldGame::is('Utd_World'));

        // An ordinary game: a session token proves the player, and the bet goes into the games' record.
        $u = $this->player(1000);
        $this->purchase($u, $u->createToken('session')->plainTextToken, 'w-caps', 100, 'UTD_WORLD')->assertJsonPath('errorCode', 0);
        $this->assertSame(900, $this->balance($u));
        $this->assertSame(1, DB::table('coin_game_users')->where('user_id', $u->id)->count(), 'a capitalised id is not the world: it is in the ranking');
        $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count());

        // The world's launch token does not open it.
        $v = $this->player(1000);
        $this->purchase($v, $this->launchToken($v), 'w-caps-token', 100, 'UTD_WORLD')->assertJsonPath('errorCode', 10003);
        $this->assertSame(1000, $this->balance($v));
    }

    public function test_the_world_cannot_add_coins_with_a_win(): void
    {
        $u = $this->player(1000);

        $this->purchase($u, $this->launchToken($u), 'w-win', 500, WorldGame::GAME_ID, 2)->assertJsonPath('errorCode', 4005);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count());
    }

    public function test_make_up_orders_refuses_the_world_game_id_and_moves_nothing(): void
    {
        $u = $this->player(1000);
        $order = 'w-makeup';
        $this->orderIds[] = $order;
        $p = ['orderId' => $order, 'gameId' => WorldGame::GAME_ID, 'roundId' => 'r-' . $order, 'uid' => $u->id, 'coin' => 400, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => ''];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['rewardType'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        $this->postJson('/api/leader-cc-game/make-up-orders', $p)->assertJsonPath('errorCode', 4006);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame(0, DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->count());
        $this->assertSame(0, DB::table('coin_game_users')->where('user_id', $u->id)->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_retry_of_a_paid_order_with_an_expired_token_answers_the_balance_and_moves_nothing(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);
        $this->purchase($u, $token, 'w-retry', 400)->assertJsonPath('errorCode', 0);
        $this->expire($token);

        $this->purchase($u, $token, 'w-retry', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);

        $this->assertSame(600, $this->balance($u));
        // A NEW order with the same expired token is still refused.
        $this->purchase($u, $token, 'w-retry-new', 400)->assertJsonPath('errorCode', 10003);
        $this->assertSame(600, $this->balance($u));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_retry_of_an_order_paid_by_someone_else_is_refused_even_with_an_expired_token(): void
    {
        $a = $this->player(1000);
        $b = $this->player(1000);
        $this->purchase($a, $this->launchToken($a), 'w-a-order', 400)->assertJsonPath('errorCode', 0);
        $bToken = $this->launchToken($b);
        $this->expire($bToken);

        $this->purchase($b, $bToken, 'w-a-order', 400)->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($b));
    }

    /**
     * An empty GAMES_WORLD_KEY (the default), or one under 16 characters, is no key: a call signed with it is refused
     * and moves nothing.
     */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_an_empty_or_short_world_key_is_no_key_so_a_call_signed_with_it_moves_nothing(): void
    {
        foreach (['', str_repeat('k', 15)] as $i => $key) {
            config(['games_world.key' => $key]);
            $u = $this->player(1000);

            $this->purchase($u, $this->launchToken($u), 'w-weak-key-' . $i, 400, signKey: $key)
                ->assertJsonPath('errorCode', 4005)->assertJsonPath('errorMsg', 'Game is not active now');

            $this->assertSame(1000, $this->balance($u), 'key of ' . strlen($key) . ' characters: nothing charged');
            $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count(), 'key of ' . strlen($key) . ' characters: no coin log line');
            $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count(), 'key of ' . strlen($key) . ' characters: no world purchase line');
        }

        // 16 characters is the shortest key that counts.
        $key = str_repeat('k', 16);
        config(['games_world.key' => $key]);
        $u = $this->player(1000);
        $this->purchase($u, $this->launchToken($u), 'w-key-16', 400, signKey: $key)->assertJsonPath('errorCode', 0);
        $this->assertSame(600, $this->balance($u));
    }

    /**
     * The world's signature is checked before its token and before the paid-order lookup, so a caller without the key
     * learns nothing about either.
     */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_the_world_signature_is_checked_before_the_token_and_the_paid_order_lookup(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);
        $this->purchase($u, $token, 'w-sign-first', 400)->assertJsonPath('errorCode', 0);
        $this->expire($token);
        $wrong = 'not-the-world-key-0123';

        // A made-up token with a wrong signature: 10004, not 10003.
        $this->purchase($u, $token, 'w-sign-new', 400, signKey: $wrong)->assertJsonPath('errorCode', 10004);
        $this->purchase($u, 'not-a-launch-token', 'w-sign-new', 400, signKey: $wrong)->assertJsonPath('errorCode', 10004);
        // A repeat of the paid order, or another amount on it, with a wrong signature: 10004 either way.
        $this->purchase($u, $token, 'w-sign-first', 400, signKey: $wrong)->assertJsonPath('errorCode', 10004);
        $this->purchase($u, $token, 'w-sign-first', 399, signKey: $wrong)->assertJsonPath('errorCode', 10004);

        // Signed with the world's key the same calls answer as before.
        $this->purchase($u, $token, 'w-sign-new', 400)->assertJsonPath('errorCode', 10003);
        $this->purchase($u, $token, 'w-sign-first', 399)->assertJsonPath('errorCode', 10003);
        $this->purchase($u, $token, 'w-sign-first', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);
        $this->assertSame(600, $this->balance($u));
    }
}
