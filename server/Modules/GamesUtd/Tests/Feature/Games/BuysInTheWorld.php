<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use App\Models\AppFeature;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Support\WorldGame;
use Modules\GamesUtd\Support\WorldLaunchToken;

/** What the two classes of these tests share. */
trait BuysInTheWorld
{
    private const KEY = 'qa-provider-key';

    /**
     * The world's own key (config games_world.key): valid for the world's game id only, where the provider's key is
     * not valid.
     */
    private const WORLD_KEY = 'qa-world-key-0123456789';

    /** @var int[] */
    private array $userIds = [];

    /** @var string[] */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['games_world.key' => self::WORLD_KEY]);
        Cache::forever('game_provider_utd', new GameProviderSetting([
            'provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => true,
        ]));
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('coin_game_users')->whereIn('user_id', $this->userIds)->delete();
            DB::table('f_games_utd__world_launch_tokens')->whereIn('user_id', $this->userIds)->delete();
            DB::table('f_games_utd__world_purchases')->whereIn('user_id', $this->userIds)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        foreach ($this->orderIds as $order) {
            DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->delete();
            DB::table('game_processed_orders')->where('order_id', hash('sha256', 'world|' . $order))->delete();
        }
        Cache::flush();
        parent::tearDown();
    }

    private function player(int $coins = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function launchToken(User $u): string
    {
        return WorldLaunchToken::issue($u->id);
    }

    private function expire(string $plain): void
    {
        DB::table('f_games_utd__world_launch_tokens')->where('token_hash', WorldLaunchToken::hash($plain))->update(['expires_at' => now()->subMinute()]);
    }

    /** The world's signature: the fields joined with a bar, the world's key last. */
    private static function worldSign(array $p, ?string $key = null): string
    {
        return md5(implode('|', [$p['orderId'], $p['gameId'], $p['roundId'], $p['uid'], $p['coin'], $p['type'], $p['rewardType'], $p['token'], $p['winId'], $p[ProviderFields::SESSION_REF], $key ?? self::WORLD_KEY]));
    }

    /** An order id as the world makes it, W + a uuid; a fixed one per label, so a test can repeat an order. */
    private static function oid(string $label): string
    {
        $h = md5($label);

        return 'W' . substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
    }

    private function purchase(User $u, string $token, string $order, int|string $coin, string $gameId = WorldGame::GAME_ID, int $type = 1, bool $raw = false, ?string $signKey = null)
    {
        $order = $raw ? $order : self::oid($order);
        $this->orderIds[] = $order;
        $p = [
            'orderId' => $order, 'gameId' => $gameId, 'roundId' => 'p-' . $order, 'uid' => $u->id,
            'coin' => $coin, 'type' => $type, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '0',
        ];
        $p['sign'] = $gameId === WorldGame::GAME_ID ? self::worldSign($p, $signKey) : md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['type']
            . $p['rewardType'] . $p['token'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function setSwitch(string $slug, bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => $slug], ['status' => $open ? 1 : 0, 'name' => $slug]);
        Cache::forget('app_feature_status_' . $slug);
    }

    /** A call signed the way a provider signs (no bars), with the given key, for any endpoint. */
    private function providerCall(string $path, array $p, string $key = self::KEY)
    {
        $this->orderIds[] = $p['orderId'];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . ($p['type'] ?? '') . $p['rewardType'] . ($p['token'] ?? '')
            . ($p['winId'] ?? '') . ($p[ProviderFields::SESSION_REF] ?? '') . $key);

        return $this->postJson('/api/leader-cc-game/' . $path, $p);
    }
}
