<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Games;

use Modules\GamesUtd\Support\ProviderFields;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Tests\TestCase;

/**
 * The provider side (API-INVENTORY.md): get-user-info on both mounts, the signature and token gates, and the
 * unknown-path answer of the bare mount. The other two calls are covered in LeaderCcOrderIdempotencyTest.
 */
final class LeaderCcProviderApiTest extends TestCase
{
    use DatabaseTransactions;

    private const KEY = 'qa-provider-key';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forever('game_provider_utd', new GameProviderSetting(['provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => true]));
    }

    /** @return array<string, mixed> */
    private function params(User $u, ?string $sign = null, string $token = 'qa-info-token', bool $withSessionRef = true): array
    {
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = ['gameId' => '101', 'uid' => $u->id, 'token' => $token];
        if ($withSessionRef) {
            $p[ProviderFields::SESSION_REF] = '9';
        }
        $p['sign'] = $sign ?? md5($p['gameId'] . $p['uid'] . $p['token'] . ($p[ProviderFields::SESSION_REF] ?? '') . self::KEY);

        return $p;
    }

    public function test_get_user_info_answers_the_player_on_the_api_mount_and_on_the_bare_mount(): void
    {
        $u = User::factory()->create(['name' => 'info-player']);
        \DB::table('users')->where('id', $u->id)->update(['coin_balance' => 777]);

        foreach (['/api/leader-cc-game/get-user-info', '/leader-cc-game/get-user-info'] as $uri) {
            $this->postJson($uri, $this->params($u))->assertOk()
                ->assertJsonPath('errorCode', 0)
                ->assertJsonPath('data.uid', $u->id)
                ->assertJsonPath('data.nickname', 'info-player')
                ->assertJsonPath('data.coin', 777)
                ->assertJsonStructure(['data' => ['avatar', 'vipLevel', 'water']]);
        }
    }

    /** vip is optional: a player with no VIP gets level 0, and the answer is the same where vip is not installed. */
    public function test_get_user_info_answers_vip_level_0_for_a_player_without_vip_whether_or_not_vip_is_installed(): void
    {
        $u = User::factory()->create(['name' => 'no-vip-player']);

        $this->postJson('/api/leader-cc-game/get-user-info', $this->params($u, null, 'qa-no-vip-token'))->assertOk()
            ->assertJsonPath('errorCode', 0)
            ->assertJsonPath('data.uid', $u->id)
            ->assertJsonPath('data.vipLevel', 0);
    }

    public function test_a_wrong_signature_a_missing_parameter_and_a_foreign_token_are_refused(): void
    {
        $u = User::factory()->create();
        $other = User::factory()->create();

        $this->assertNotSame(0, $this->postJson('/api/leader-cc-game/get-user-info', $this->params($u, 'bad-sign'))->json('errorCode'));

        $missing = $this->params($u);
        unset($missing['token']);
        $this->postJson('/api/leader-cc-game/get-user-info', $missing)->assertJsonPath('errorCode', 4005);

        $foreign = $this->params($other, null, 'qa-foreign-token');
        $foreign['uid'] = $u->id;
        $foreign['sign'] = md5($foreign['gameId'] . $foreign['uid'] . $foreign['token'] . $foreign[ProviderFields::SESSION_REF] . self::KEY);
        $this->postJson('/api/leader-cc-game/get-user-info', $foreign)->assertJsonPath('errorCode', 10003);
    }

    public function test_get_user_info_without_the_session_reference_passes_when_signed_and_is_refused_when_the_signature_is_wrong(): void
    {
        $u = User::factory()->create(['name' => 'no-ref-player']);

        $this->postJson('/api/leader-cc-game/get-user-info', $this->params($u, null, 'qa-info-token', false))
            ->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.uid', $u->id);

        $bad = $this->postJson('/api/leader-cc-game/get-user-info', $this->params($u, 'bad-sign', 'qa-info-token', false));
        $this->assertNotSame(0, $bad->json('errorCode'));
        $this->assertNotSame(4005, $bad->json('errorCode'), 'a wrong signature is a signature refusal, not a missing-parameter one');
    }

    public function test_a_closed_provider_answers_not_active(): void
    {
        Cache::forever('game_provider_utd', new GameProviderSetting(['provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => false]));

        $this->postJson('/api/leader-cc-game/get-user-info', $this->params(User::factory()->create()))->assertJsonPath('errorCode', 4005);
    }

    public function test_an_unknown_path_on_the_bare_mount_is_an_error_never_a_fake_success(): void
    {
        $this->postJson('/leader-cc-game/anything-else', ['x' => 1])->assertOk()->assertJsonPath('errorCode', 4005)->assertJsonPath('errorMsg', 'unknown path');
    }
}
