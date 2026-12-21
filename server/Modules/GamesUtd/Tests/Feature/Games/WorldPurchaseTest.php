<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Support\WorldGame;
use Modules\GamesUtd\Support\WorldLaunchToken;
use Tests\TestCase;

/**
 * A purchase in the virtual world comes through change-balance with the game id utd_world. It moves the wallet but is
 * not a bet: no row in the games' record. Only the world's own launch token proves the player; a session token, an
 * expired, replaced or removed token and another player's token get 10003 and move nothing. The world only charges
 * (type 2 is refused) and never uses make-up-orders.
 */
class WorldPurchaseTest extends TestCase
{
    use BuysInTheWorld;

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_world_purchase_with_a_launch_token_moves_the_wallet_and_leaves_the_games_record_alone(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);

        $this->purchase($u, $token, 'w-ok', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);

        $this->assertSame(600, $this->balance($u));
        $this->assertSame(0, DB::table('coin_game_users')->where('user_id', $u->id)->count(), 'a purchase is not a bet: nothing for the ranking');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', 'games_world_purchase')->count(), 'charged under the world own ledger type');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', 'coin_game')->count(), 'not logged as a game bet');
        $this->assertSame(1, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->where('order_hash', hash('sha256', self::oid('w-ok')))->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_the_same_order_twice_charges_once(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);

        $this->purchase($u, $token, 'w-twice', 400)->assertJsonPath('errorCode', 0);
        $this->purchase($u, $token, 'w-twice', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);

        $this->assertSame(600, $this->balance($u));
        $this->assertSame(1, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_short_balance_is_refused_with_4004_and_nothing_is_kept(): void
    {
        $u = $this->player(300);

        $this->purchase($u, $this->launchToken($u), 'w-short', 400)->assertJsonPath('errorCode', 4004);

        $this->assertSame(300, $this->balance($u));
        $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count());
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', 'games_world_purchase')->count());
        // The refused order is not claimed: it can still be paid once the balance is there.
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 1000]);
        $this->purchase($u, $this->launchToken($u), 'w-short', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);
    }

    public function test_an_amount_that_is_not_a_whole_positive_number_is_refused_before_any_cast(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);

        foreach (['400.5', '-5', '0', '1e3', 'abc', '+400', '0400'] as $i => $coin) {
            $this->purchase($u, $token, 'w-bad-' . $i, $coin)->assertJsonPath('errorCode', 4005);
        }

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_the_wallet_key_alone_stops_a_second_charge_and_a_replay_is_a_success(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);
        $this->purchase($u, $token, 'w-key', 400)->assertJsonPath('errorCode', 0);

        // The order claim and the world's line are gone; the wallet's key still holds the one charge.
        DB::table('game_processed_orders')->where('order_id', hash('sha256', 'world|' . self::oid('w-key')))->delete();
        DB::table('f_games_utd__world_purchases')->where('order_hash', hash('sha256', self::oid('w-key')))->delete();
        $this->purchase($u, $token, 'w-key', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);

        $this->assertSame(600, $this->balance($u));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', 'games_world_purchase')->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_the_world_never_pays_a_player_and_has_no_way_to_refund(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);
        $this->purchase($u, $token, 'w-pay', 400)->assertJsonPath('errorCode', 0);
        $this->purchase($u, $token, 'w-win', 400, WorldGame::GAME_ID, 2)->assertJsonPath('errorCode', 4005);

        $this->assertSame(600, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', '!=', 'games_world_purchase')->where('type', '!=', 'coin_game')->count(), 'the only line is the purchase');

        // No code of the world credits the wallet.
        $files = array_merge(glob(base_path('Modules/GamesWorld/{Http/Controllers,Providers,Routes}/*.php'), GLOB_BRACE) ?: [], [base_path('Modules/GamesUtd/Support/WorldGame.php'), base_path('Modules/GamesUtd/Support/WorldLaunchToken.php')]);
        foreach ($files as $file) {
            $this->assertStringNotContainsString('credit_coins', (string) file_get_contents($file), $file);
            $this->assertStringNotContainsString('CoinCredit', (string) file_get_contents($file), $file);
        }
    }

    public function test_an_order_id_that_is_not_w_and_a_uuid_is_refused_and_nothing_is_charged(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);

        foreach (['w-plain', 'W123', 'w' . substr(self::oid('x'), 1), self::oid('x') . 'a', 'W' . strtoupper(substr(self::oid('x'), 1))] as $bad) {
            $this->purchase($u, $token, $bad, 400, WorldGame::GAME_ID, 1, true)->assertJsonPath('errorCode', 4005);
        }

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_key_that_already_holds_another_amount_is_a_refusal_not_a_success(): void
    {
        $u = $this->player(1000);
        $token = $this->launchToken($u);
        $this->purchase($u, $token, 'w-conflict', 400)->assertJsonPath('errorCode', 0);

        // The same order with another amount, after its claim and line are gone: the wallet's key holds a 400 charge.
        DB::table('game_processed_orders')->where('order_id', hash('sha256', 'world|' . self::oid('w-conflict')))->delete();
        DB::table('f_games_utd__world_purchases')->where('order_hash', hash('sha256', self::oid('w-conflict')))->delete();
        $this->purchase($u, $token, 'w-conflict', 900)->assertJsonPath('errorCode', 4005);

        $this->assertSame(600, $this->balance($u));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', 'games_world_purchase')->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_an_order_paid_by_one_player_is_not_a_success_for_another_player_with_a_live_token(): void
    {
        $a = $this->player(1000);
        $b = $this->player(1000);
        $this->purchase($a, $this->launchToken($a), 'x-order', 400)->assertJsonPath('errorCode', 0);

        $this->purchase($b, $this->launchToken($b), 'x-order', 400)->assertJsonPath('errorCode', 4005);

        $this->assertSame(1000, $this->balance($b), 'nothing is charged to B and nothing is claimed for B');
        $this->assertSame(600, $this->balance($a));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_replay_with_another_amount_is_a_refusal_not_a_success(): void
    {
        $a = $this->player(1000);
        $token = $this->launchToken($a);
        $this->purchase($a, $token, 'y-order', 400)->assertJsonPath('errorCode', 0);

        $this->purchase($a, $token, 'y-order', 1)->assertJsonPath('errorCode', 4005);

        $this->assertSame(600, $this->balance($a));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_paid_order_is_confirmed_after_the_player_enters_again_and_with_no_token_at_all(): void
    {
        $a = $this->player(1000);
        $old = $this->launchToken($a);
        $this->purchase($a, $old, 'z-order', 400)->assertJsonPath('errorCode', 0);
        $this->launchToken($a); // a new entry deletes the old token

        $this->purchase($a, $old, 'z-order', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);
        $this->purchase($a, 'not-a-launch-token', 'z-order', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);

        $this->assertSame(600, $this->balance($a), 'no second charge');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $a->id)->where('type', 'games_world_purchase')->count());
        // A different amount, or a new order, still needs a live token.
        $this->purchase($a, 'not-a-launch-token', 'z-order', 399)->assertJsonPath('errorCode', 10003);
        $this->purchase($a, 'not-a-launch-token', 'z-new', 400)->assertJsonPath('errorCode', 10003);
    }

    public function test_the_providers_key_does_not_sign_the_world_and_the_worlds_key_signs_nothing_else(): void
    {
        $a = $this->player(1000);
        $token = $this->launchToken($a);
        $order = self::oid('k-order');
        $this->orderIds[] = $order;
        $p = ['orderId' => $order, 'gameId' => WorldGame::GAME_ID, 'roundId' => 'p', 'uid' => $a->id, 'coin' => 400, 'type' => 1, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '0'];

        // The world's game id signed with the provider's key is refused.
        $old = $p + ['sign' => md5($order . WorldGame::GAME_ID . 'p' . $a->id . '400' . '1' . '1' . $token . '' . '0' . self::KEY)];
        $this->postJson('/api/leader-cc-game/change-balance', $old)->assertJsonPath('errorCode', 10004);
        $this->postJson('/api/leader-cc-game/change-balance', $p + ['sign' => self::worldSign($p, self::KEY)])->assertJsonPath('errorCode', 10004);
        // A signature without bars is refused even with the world's key.
        $this->postJson('/api/leader-cc-game/change-balance', $p + ['sign' => md5($order . WorldGame::GAME_ID . 'p' . $a->id . '400' . '1' . '1' . $token . '' . '0' . self::WORLD_KEY)])->assertJsonPath('errorCode', 10004);
        $this->assertSame(1000, $this->balance($a));

        // The world's key on a make-up order for any other game: refused, nothing credited, nothing claimed.
        $m = ['orderId' => self::oid('m-order'), 'gameId' => 'anygame', 'roundId' => 'r', 'uid' => $a->id, 'coin' => 5000000, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => ''];
        $this->orderIds[] = $m['orderId'];
        $m['sign'] = md5($m['orderId'] . $m['gameId'] . $m['roundId'] . $m['uid'] . $m['coin'] . $m['rewardType'] . $m['winId'] . $m[ProviderFields::SESSION_REF] . self::WORLD_KEY);
        $this->postJson('/api/leader-cc-game/make-up-orders', $m)->assertJsonPath('errorCode', 10004);
        $this->assertSame(1000, $this->balance($a));
        $this->assertSame(0, DB::table('game_processed_orders')->where('order_id', hash('sha256', $m['orderId']))->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_make_up_order_cannot_take_a_world_order_id_first(): void
    {
        $a = $this->player(1000);
        $this->providerCall('make-up-orders', ['orderId' => self::oid('n-order'), 'gameId' => 'anygame', 'roundId' => 'r', 'uid' => $a->id, 'coin' => 7, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => '']);

        $before = $this->balance($a);
        $this->purchase($a, $this->launchToken($a), 'n-order', 400)->assertJsonPath('errorCode', 0);

        $this->assertSame($before - 400, $this->balance($a), 'the world order is charged: its claim is in its own namespace');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $a->id)->where('type', 'games_world_purchase')->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_with_the_games_utd_switch_closed_the_whole_add_on_answers_404_and_nothing_moves(): void
    {
        $a = $this->player(1000);
        $token = $this->launchToken($a);
        $this->purchase($a, $token, 'g-order', 400)->assertJsonPath('errorCode', 0);
        $this->setSwitch('games_utd', false);
        try {
            // The switch of games_utd closes the route: the answer is the platform's not-found with no errorCode, for
            // a paid order and for a new one alike. Nothing is charged, and the world repeats an unknown order with
            // the same id.
            foreach (['g-order' => 400, 'g-new' => 100] as $label => $coin) {
                $res = $this->purchase($a, $token, $label, $coin);
                $res->assertStatus(404)->assertJsonPath('success', false)->assertJsonPath('code', 'common.not_found');
                $this->assertNull($res->json('errorCode'), $label);
            }
        } finally {
            $this->setSwitch('games_utd', true);
        }
        $this->assertSame(600, $this->balance($a), 'nothing was charged while it was closed');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $a->id)->where('type', 'games_world_purchase')->count());
        // Open again: the paid order is answered as a success and the new one is charged.
        $this->purchase($a, $token, 'g-order', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);
        $this->purchase($a, $token, 'g-new', 100)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 500);
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_with_the_inner_games_switch_closed_a_new_world_order_is_refused_and_a_paid_repeat_still_answers(): void
    {
        $a = $this->player(1000);
        $token = $this->launchToken($a);
        $this->purchase($a, $token, 'i-order', 400)->assertJsonPath('errorCode', 0);
        $this->setSwitch('games', false);
        try {
            // Closing `games` does not close the route, so the provider can settle. A NEW world order is refused
            // (4004, nothing charged), and a repeat of a paid order is still a success.
            $this->purchase($a, $token, 'i-new', 100)->assertJsonPath('errorCode', 4004);
            $this->purchase($a, $token, 'i-order', 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 600);
        } finally {
            $this->setSwitch('games', true);
        }
        $this->assertSame(600, $this->balance($a), 'only the first order was charged');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $a->id)->where('type', 'games_world_purchase')->count());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_with_games_world_closed_a_world_purchase_is_a_clear_refusal_not_a_server_error(): void
    {
        $a = $this->player(1000);
        $token = $this->launchToken($a);
        $this->setSwitch('games_world', false);
        try {
            $res = $this->purchase($a, $token, 'c-order', 100);
            $this->assertSame(4004, $res->json('errorCode'));
        } finally {
            $this->setSwitch('games_world', true);
        }
        $this->assertSame(1000, $this->balance($a));
        $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $a->id)->count());
        // The refused order is not claimed: it can be paid once the world is open.
        $this->purchase($a, $token, 'c-order', 100)->assertJsonPath('errorCode', 0);
    }

    /**
     * Without the world add-on the wallet does not know the charge reason: the answer is a clear refusal (4004),
     * nothing is charged and the order is not taken.
     */
    #[\PHPUnit\Framework\Attributes\Group('without:GamesWorld')]
    public function test_without_the_world_installed_a_signed_world_purchase_is_a_clear_refusal_and_moves_nothing(): void
    {
        $this->assertArrayNotHasKey('games_world', \App\Support\FeatureSwitch::manifests(), 'this test is the server without the world');
        $u = $this->player(1000);
        $token = $this->launchToken($u);

        $this->purchase($u, $token, 'no-world', 100)->assertOk()->assertJsonPath('errorCode', 4004);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count(), 'no ledger line');
        $this->assertSame(0, DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->count(), 'no purchase line');
        $this->assertSame(0, DB::table('game_processed_orders')->where('order_id', hash('sha256', 'world|' . self::oid('no-world')))->count(), 'the order is not taken');
    }

    public function test_the_player_must_be_a_plain_whole_number_in_the_world_call(): void
    {
        $a = $this->player(1000);
        $token = $this->launchToken($a);

        foreach (['0' . $a->id, $a->id . 'abc', '-' . $a->id, $a->id . '.0', '+' . $a->id, ''] as $i => $uid) {
            $p = ['orderId' => self::oid('u-' . $i), 'gameId' => WorldGame::GAME_ID, 'roundId' => 'p', 'uid' => $uid, 'coin' => 100, 'type' => 1, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '0'];
            $this->orderIds[] = $p['orderId'];
            $this->postJson('/api/leader-cc-game/change-balance', $p + ['sign' => self::worldSign($p)])->assertJsonPath('errorCode', 4005);
        }
        $this->assertSame(1000, $this->balance($a));
    }

    public function test_the_middleware_never_hands_the_exception_text_to_the_caller(): void
    {
        $source = (string) file_get_contents(base_path('Modules/GamesUtd/Http/Middleware/VerifyLeaderCCMiddleWare.php'));

        $this->assertStringNotContainsString("'details'", $source);
        $this->assertStringContainsString("Log::error('leader-cc middleware failed'", $source);
    }
}
