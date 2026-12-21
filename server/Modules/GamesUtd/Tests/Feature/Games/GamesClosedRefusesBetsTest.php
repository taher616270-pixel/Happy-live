<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Support\ProviderFields;
use Tests\TestCase;

/**
 * With the `games` switch closed a new bet is refused (4004) and moves nothing, while a win and a make-up order still
 * settle. The last test records that the world's route stays open in that state.
 */
final class GamesClosedRefusesBetsTest extends TestCase
{
    private const KEY = 'qa-provider-key';
    private array $userIds = [];
    private array $orderIds = [];
    private array $was = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::forever('game_provider_utd', new GameProviderSetting(['provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => true]));
        foreach (['games', 'games_utd', 'games_world'] as $s) {
            $this->was[$s] = AppFeature::query()->where('slug', $s)->value('status');
        }
        $this->sw('games_utd', true);
    }

    protected function tearDown(): void
    {
        foreach ($this->was as $s => $v) {
            if ($v !== null) { $this->sw($s, (int) $v === 1); }
        }
        if ($this->userIds) {
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('coin_game_users')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        foreach ($this->orderIds as $o) {
            DB::table('game_processed_orders')->where('order_id', hash('sha256', $o))->delete();
        }
        Cache::flush();
        parent::tearDown();
    }

    private function sw(string $slug, bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => $slug], ['status' => $open ? 1 : 0, 'name' => $slug]);
        Cache::forget('app_feature_status_' . $slug);
        \App\Support\FeatureSwitch::flush();
    }

    private function player(int $coins = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);
        $this->userIds[] = $u->id;
        return $u;
    }

    private function bal(User $u): int { return (int) DB::table('users')->where('id', $u->id)->value('coin_balance'); }

    private function bet(User $u, string $order, int $type, int $coin)
    {
        $this->orderIds[] = $order;
        $token = 'qa-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = ['orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id, 'coin' => $coin, 'type' => $type, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9'];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['type'] . $p['rewardType'] . $p['token'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);
        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    private function makeUp(User $u, string $order, int $coin)
    {
        $this->orderIds[] = $order;
        $p = ['orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id, 'coin' => $coin, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => ''];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['rewardType'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);
        return $this->postJson('/api/leader-cc-game/make-up-orders', $p);
    }

    public function test_ordinary_bet_refused_with_games_closed_nothing_moves(): void
    {
        $u = $this->player(1000);
        $this->sw('games', false);
        $this->bet($u, 'y-bet', 1, 300)->assertStatus(200)->assertJsonPath('errorCode', 4004);
        $this->assertSame(1000, $this->bal($u));
        $this->assertSame(0, DB::table('coin_game_users')->where('user_id', $u->id)->count());
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
        // The refused order was not claimed: with games open the same order id works.
        $this->sw('games', true);
        $this->bet($u, 'y-bet', 1, 300)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 700);
    }

    public function test_win_and_makeup_still_settle_with_games_closed(): void
    {
        $u = $this->player(1000);
        $this->sw('games', false);
        $this->bet($u, 'y-win', 2, 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1400);
        $this->makeUp($u, 'y-mu', 100)->assertJsonPath('errorCode', 0);
        $this->assertSame(1500, $this->bal($u));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_with_only_games_closed_the_addon_and_the_world_route_stay_on_until_the_world_checks_games(): void
    {
        $this->sw('games_world', true);
        $this->sw('games', false);
        $this->assertTrue(\App\Support\FeatureSwitch::isOn('games_utd'), 'callbacks, panel, world: all on');
        $this->assertTrue(\App\Support\FeatureSwitch::isOn('games_world'), 'the world route stays open (it was 404 with the old parent chain): the world must check games itself before it comes back');
        $this->sw('games', true);
        $this->sw('games_utd', false);
        $this->assertFalse(\App\Support\FeatureSwitch::isOn('games_world'));
        $this->assertFalse(\App\Support\FeatureSwitch::isOn('games_utd'));
    }
}
