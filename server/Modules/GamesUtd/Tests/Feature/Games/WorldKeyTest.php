<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Support\WorldLaunchToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The world's key guard, worldKey() in VerifyLeaderCCMiddleWare: empty by default, and nothing under 16 characters is
 * a key.
 */
class WorldKeyTest extends TestCase
{
    private const PROVIDER_KEY = 'qa-provider-key-world';

    private array $userIds = [];

    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::forever('game_provider_utd', new GameProviderSetting([
            'provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::PROVIDER_KEY, 'is_active' => true,
        ]));
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('coin_game_users')->whereIn('user_id', $this->userIds)->delete();
            DB::table('f_games_utd__world_launch_tokens')->whereIn('user_id', $this->userIds)->delete();
            DB::table('f_games_utd__world_purchases')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        foreach ($this->orderIds as $o) {
            DB::table('game_processed_orders')->whereIn('order_id', [hash('sha256', $o), hash('sha256', 'world|' . $o)])->delete();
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

    private static function oid(string $l): string
    {
        $h = md5('world-' . $l);

        return 'W' . substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
    }

    private function bal(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    /** A world purchase of 400, signed the world's way with exactly $key. */
    private function buy(User $u, string $token, string $orderId, string $key)
    {
        $p = ['orderId' => $orderId, 'gameId' => 'utd_world', 'roundId' => 'r', 'uid' => $u->id, 'coin' => 400, 'type' => 1, 'rewardType' => 1,
            'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '0'];
        $this->orderIds[] = $orderId;
        $f = [$p['orderId'], $p['gameId'], $p['roundId'], $p['uid'], $p['coin'], $p['type'], $p['rewardType'], $p['token'], $p['winId'], $p[ProviderFields::SESSION_REF]];
        $p['sign'] = md5(implode('|', $f) . '|' . $key);

        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    private function info(User $u, string $token, string $key)
    {
        $p = ['gameId' => 'utd_world', 'uid' => $u->id, 'token' => $token, ProviderFields::SESSION_REF => '0'];
        $p['sign'] = md5(implode('|', [$p['gameId'], $p['uid'], $p['token'], $p[ProviderFields::SESSION_REF]]) . '|' . $key);

        return $this->postJson('/api/leader-cc-game/get-user-info', $p);
    }

    private function assertNothingMoved(User $u, string $orderId): void
    {
        $this->assertSame(1000, $this->bal($u), 'coins moved');
        $this->assertFalse(DB::table('f_games_utd__world_purchases')->where('user_id', $u->id)->exists(), 'a world purchase line was written');
        $this->assertFalse(DB::table('game_processed_orders')->where('order_id', hash('sha256', 'world|' . $orderId))->exists(), 'the order was claimed');
        $this->assertFalse(DB::table('user_coin_logs')->where('user_id', $u->id)->exists(), 'a coin log line was written');
    }

    /** @return array<string, array{mixed}> */
    public static function keysThatAreNotKeys(): array
    {
        return [
            'the default (empty)' => [''],
            'unset (null)' => [null],
            'one character' => ['k'],
            '15 characters, one under the floor' => [str_repeat('k', 15)],
        ];
    }

    #[DataProvider('keysThatAreNotKeys')]
    public function test_a_world_key_that_is_not_a_key_refuses_a_purchase_signed_with_it_and_moves_nothing(mixed $key): void
    {
        config(['games_world.key' => $key]);
        $a = $this->player();
        $t = WorldLaunchToken::issue($a->id);
        $o = self::oid('notakey-' . var_export($key, true));

        $r = $this->buy($a, $t, $o, (string) $key);

        $r->assertJsonPath('errorCode', 4005);
        $r->assertJsonPath('errorMsg', 'Game is not active now');
        $this->assertNothingMoved($a, $o);
    }

    #[DataProvider('keysThatAreNotKeys')]
    public function test_a_world_key_that_is_not_a_key_does_not_read_a_player(mixed $key): void
    {
        config(['games_world.key' => $key]);
        $a = $this->player();
        $t = WorldLaunchToken::issue($a->id);

        $r = $this->info($a, $t, (string) $key);

        $r->assertJsonPath('errorCode', 4005);
        $this->assertNull($r->json('data.coin'), 'the balance was read');
    }

    public function test_a_world_key_of_an_array_is_not_a_key(): void
    {
        config(['games_world.key' => ['a-long-enough-key-0123']]);
        $a = $this->player();
        $t = WorldLaunchToken::issue($a->id);
        $o = self::oid('array');

        $this->buy($a, $t, $o, 'Array')->assertJsonPath('errorCode', 4005);
        $this->assertNothingMoved($a, $o);
    }

    public function test_with_no_world_key_the_provider_key_still_cannot_sign_the_world(): void
    {
        config(['games_world.key' => '']);
        $a = $this->player();
        $t = WorldLaunchToken::issue($a->id);
        $o = self::oid('provider-fallback');

        $this->buy($a, $t, $o, self::PROVIDER_KEY)->assertJsonPath('errorCode', 4005);
        $this->assertNothingMoved($a, $o);
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_a_16_character_key_is_the_floor_and_charges_once(): void
    {
        $key = str_repeat('k', 16);
        config(['games_world.key' => $key]);
        $a = $this->player();
        $t = WorldLaunchToken::issue($a->id);
        $o = self::oid('floor');

        $this->buy($a, $t, $o, $key)->assertJsonPath('errorCode', 0);
        $this->assertSame(600, $this->bal($a));
        // One character less of the same key: refused, nothing more moves.
        $this->buy($a, $t, self::oid('floor-2'), substr($key, 0, 15))->assertJsonPath('errorCode', 10004);
        $this->assertSame(600, $this->bal($a));
    }
}
