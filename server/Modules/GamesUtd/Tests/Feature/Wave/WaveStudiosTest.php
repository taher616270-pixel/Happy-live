<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Support\ProviderFields;

/**
 * "Game studio 1" and "Game studio 2" are open together; closing one stops only its own games; the provider's name
 * never appears in anything the app or the player receives.
 */
class WaveStudiosTest extends WaveContractTestCase
{
    private const KEY = 'qa-provider-key';

    /** @var string[] */
    private array $orders = [];

    /** The app's endpoint that lists the open studios and their games. */
    private const STUDIOS_PATH = '/api/games-utd/studios';

    private const REAL_NAMES = '/wave|leader|quantum|nexus|wavegames/i';

    private function setLeaderOpen(bool $open): void
    {
        Cache::forever('game_provider_utd', new GameProviderSetting([
            'provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => $open,
        ]));
    }

    private function leaderGetUserInfo(\App\Models\User $u)
    {
        $token = 'qa-studio-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        DB::table('profiles')->updateOrInsert(['user_id' => $u->id], ['created_at' => now(), 'updated_at' => now()]);
        $p = ['gameId' => '101', 'uid' => $u->id, 'token' => $token, ProviderFields::SESSION_REF => '9'];
        $p['sign'] = md5($p['gameId'] . $p['uid'] . $p['token'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/get-user-info', $p);
    }

    private function leaderBet(\App\Models\User $u, string $order, int $coin)
    {
        $token = 'qa-studio-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = ['orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id, 'coin' => $coin,
            'type' => 1, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9'];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['type']
            . $p['rewardType'] . $p['token'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);
        $this->orders[] = hash('sha256', $order);
        DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->delete();

        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    protected function tearDown(): void
    {
        if ($this->orders) {
            DB::table('game_processed_orders')->whereIn('order_id', $this->orders)->delete();
        }
        parent::tearDown();
    }

    public function test_both_studios_work_at_the_same_time_on_the_same_wallet(): void
    {
        $this->setLeaderOpen(true);
        $this->setProjectEnabled(true);
        $u = $this->player(1000);

        $this->assertSame(0, $this->leaderGetUserInfo($u)->json('errorCode'), 'studio 1 is open but refused');
        $this->bet($this->issueToken($u), 100)->assertOk()->assertJsonPath('data.balance', 900);
        $this->assertSame(0, $this->leaderBet($u, 'studio-both-1', 50)->json('errorCode'));
        $this->assertSame(850, $this->coins($u), 'the two studios must debit one shared coin balance');
    }

    public function test_closing_studio_2_stops_wave_only(): void
    {
        $this->setLeaderOpen(true);
        $this->setProjectEnabled(false);
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $r = $this->bet($t, 100);
        $this->assertNotSame(200, $r->getStatusCode(), 'a closed studio still took a bet');
        $r->assertJsonPath('success', false);
        $this->assertNotSame(200, $this->userInfo($t)->getStatusCode());
        $this->assertSame(1000, $this->coins($u));

        $this->assertSame(0, $this->leaderGetUserInfo($u)->json('errorCode'), 'closing Wave broke LeaderCC');
        $this->assertSame(0, $this->leaderBet($u, 'studio-two-closed', 50)->json('errorCode'));
        $this->assertSame(950, $this->coins($u));
    }

    public function test_closing_studio_1_stops_leadercc_only(): void
    {
        $this->setLeaderOpen(false);
        $this->setProjectEnabled(true);
        $u = $this->player(1000);

        $this->assertSame(4005, $this->leaderBet($u, 'studio-one-closed', 50)->json('errorCode'), 'a closed studio still took a LeaderCC bet');
        $this->assertSame(1000, $this->coins($u));

        $this->bet($this->issueToken($u), 100)->assertOk()->assertJsonPath('data.balance', 900);
    }

    public function test_both_closed_nothing_moves(): void
    {
        $this->setLeaderOpen(false);
        $this->setProjectEnabled(false);
        $u = $this->player(1000);

        $this->assertNotSame(200, $this->bet($this->issueToken($u), 100)->getStatusCode());
        $this->assertSame(4005, $this->leaderBet($u, 'studio-all-closed', 50)->json('errorCode'));
        $this->assertSame(1000, $this->coins($u));
    }

    public function test_closing_the_wave_studio_closes_sessions_opened_before(): void
    {
        $this->setLeaderOpen(true);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $this->setProjectEnabled(false);
        $this->assertNotSame(200, $this->win($t, 200)->getStatusCode(), 'a session opened before the close kept paying');
        $this->assertSame(900, $this->coins($u));

        $this->setProjectEnabled(true);
        $this->assertSame(200, $this->userInfo($t)->getStatusCode(), 'reopening the studio should let the still-valid token work again');
    }

    public function test_wave_answers_never_name_the_real_provider(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $bodies = [
            $this->userInfo($t)->getContent(),
            $this->bet($t, 100)->getContent(),
            $this->win($t, 100)->getContent(),
            $this->bet($t, 999999)->getContent(),            // refusal text
            $this->userInfo(null)->getContent(),              // 401 text
            $this->userInfo('junk')->getContent(),            // 233 text
        ];
        foreach ($bodies as $i => $body) {
            $this->assertDoesNotMatchRegularExpression(self::REAL_NAMES, (string) $body, "answer #{$i} leaks a provider name");
        }
        $this->assertStringNotContainsString($t, $this->bet($t, 1)->getContent(), 'the token is echoed back');
    }

    public function test_the_app_studio_list_shows_numbers_never_provider_names(): void
    {
        $this->setLeaderOpen(true);
        $this->setProjectEnabled(true);
        $u = $this->player(1000);

        $r = $this->withToken($u->createToken('session')->plainTextToken)->getJson(self::STUDIOS_PATH);

        $r->assertOk();
        $this->assertDoesNotMatchRegularExpression(self::REAL_NAMES, $r->getContent(), 'studio list leaks a real provider name');
        $this->assertMatchesRegularExpression('/(?:\x{0627}\x{0633}\x{062A}\x{0648}\x{062F}\x{064A}\x{0648}|studio)/iu', $r->getContent());
        $this->assertCount(2, $r->json('data.studios') ?? $r->json('studios') ?? [], 'both open studios must be listed');
    }

    public function test_a_closed_studio_is_missing_from_the_app_list_and_the_other_stays(): void
    {
        $this->setLeaderOpen(true);
        $this->setProjectEnabled(false);
        $u = $this->player(1000);

        $r = $this->withToken($u->createToken('session')->plainTextToken)->getJson(self::STUDIOS_PATH);

        $r->assertOk();
        $this->assertCount(1, $r->json('data.studios') ?? $r->json('studios') ?? []);
    }

    public function test_existing_leadercc_clients_do_not_notice_wave(): void
    {
        // A server that never configured the second studio: the first studio's bet and replay behave as before.
        $this->setLeaderOpen(true);
        $this->setProjectEnabled(false);
        $u = $this->player(1000);

        $this->assertSame(0, $this->leaderBet($u, 'studio-legacy-1', 100)->json('errorCode'));
        $this->assertSame(900, $this->coins($u));
        $this->assertSame(0, DB::table(self::T_FLOWS)->where('user_id', $u->id)->count(), 'a LeaderCC call wrote a Wave row');
        $this->assertSame(0, DB::table(self::T_SESSIONS)->where('user_id', $u->id)->count());
    }

    public function test_a_wave_bet_does_not_touch_the_leadercc_ledger(): void
    {
        $this->setLeaderOpen(true);
        $u = $this->player(1000);

        $this->bet($this->issueToken($u), 100)->assertOk();

        $this->assertSame(0, DB::table('coin_game_users')->where('user_id', $u->id)->count(), 'Wave wrote into the LeaderCC ledger');
    }
}
