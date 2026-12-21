<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use Modules\GamesUtd\Support\ProviderFields;
use App\Events\Users\UserActivity;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Tests\TestCase;

/**
 * A round played is an activity kind (`games.match_played`) that the games declare and raise from the provider's
 * settle call, so a daily task can count rounds. One bet = one round; a replay and a win count nothing more.
 */
class GameRoundIsATaskActivityTest extends TestCase
{
    private const KEY = 'qa-provider-key';

    /** @var int[] */
    private array $userIds = [];

    /** @var string[] */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forever('game_provider_utd', new GameProviderSetting([
            'provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => true,
        ]));
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('coin_game_users')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        foreach ($this->orderIds as $order) {
            DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->delete();
        }
        parent::tearDown();
    }

    private function player(): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 1000]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function settle(User $u, string $order, int $type)
    {
        $this->orderIds[] = $order;
        $token = 'qa-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = [
            'orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id,
            'coin' => 50, 'type' => $type, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9',
        ];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['type']
            . $p['rewardType'] . $p['token'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    public function test_the_games_feature_declares_the_round_played_kind_for_the_task_form(): void
    {
        $this->assertSame('Play a game round', UserActivity::kinds()['games.match_played'] ?? null);
    }

    public function test_a_bet_raises_one_round_played_activity_and_its_replay_none(): void
    {
        Event::fake([UserActivity::class]);
        $u = $this->player();

        $this->settle($u, 'task-bet-1', 1)->assertJsonPath('errorCode', 0);
        $this->settle($u, 'task-bet-1', 1)->assertJsonPath('errorCode', 0);

        Event::assertDispatchedTimes(UserActivity::class, 1);
        Event::assertDispatched(UserActivity::class, fn (UserActivity $e) => $e->userId === $u->id
            && $e->kind === 'games.match_played' && $e->amount === 1 && $e->session === 'games.task-bet-1');
    }

    public function test_a_win_payout_and_a_refused_bet_are_not_a_round(): void
    {
        Event::fake([UserActivity::class]);
        $u = $this->player();

        $this->settle($u, 'task-win-1', 2)->assertJsonPath('errorCode', 0);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 10]);
        $this->settle($u, 'task-broke-1', 1)->assertJsonPath('errorCode', 4004);

        Event::assertNotDispatched(UserActivity::class);
    }
}
