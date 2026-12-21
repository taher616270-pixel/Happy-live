<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\Wave\WaveTokenService;
use Modules\GamesUtd\Support\Wave\WaveSettings;
use Tests\TestCase;

/**
 * Shared base of the second studio's wire tests:
 *   GET  /wave/game/userInfo    Authorization: Bearer <token>
 *   POST /wave/game/submitFlow  {"betAmount": int, "type": 1 (bet, subtract) | 2 (win, add)}
 *   answers {"success":bool,"message":string,"data":{id,balance,name,profilePicture}}
 *   errors: 401 token missing, 233 invalid token, 404 user not found (userInfo), 422 user not found / invalid body (submitFlow).
 *
 * Every name that belongs to the implementation is declared once at the top, so the tests never repeat it.
 *
 * Not DatabaseTransactions: the lock test needs a second real connection. Every row a test creates is removed in
 * tearDown.
 */
abstract class WaveContractTestCase extends TestCase
{
    use \Modules\GamesUtd\Tests\Support\PlantsGamesNotifications;

    // Names of the implementation

    /** The statuses of a flow line. */
    protected const ST_APPLIED   = 'applied';
    protected const ST_DUPLICATE = 'duplicate';
    protected const ST_REJECTED  = 'rejected';
    protected const ST_HELD      = 'held';

    protected const PATH_USER_INFO  = '/wave/game/userInfo';
    protected const PATH_SUBMIT     = '/wave/game/submitFlow';

    protected const GAME_ID = '16';

    /** The address the studio calls from. Every request of these tests comes from it, unless fromIp() changes it. */
    protected const PROVIDER_IP = '203.0.113.9';

    /** The tables of the sessions and the flows. */
    protected const T_SESSIONS = 'f_games_utd__wave_sessions';
    protected const T_FLOWS    = 'f_games_utd__wave_flows';
    protected const T_STUDIOS  = 'f_games_utd__studios';

    protected function issueToken(User $u, string $gameId = self::GAME_ID): string
    {
        return app(WaveTokenService::class)->issue($u->id, $gameId, 'test')['token'];
    }

    protected function closeSessionsOf(User $u): void
    {
        app(WaveTokenService::class)->closeForUser($u->id);
    }

    /** The studio's switch and its test key: it is open only with a saved key. */
    protected function setProjectEnabled(bool $enabled): void
    {
        if (DB::table(self::T_STUDIOS)->where('provider_code', 'wave')->doesntExist()) {
            $this->createdWaveStudio = true;
        }
        WaveSettings::save(['env' => 'test', 'test_app_key' => 'qa-test-key-1']);
        \Modules\GamesUtd\Support\Studios\StudioNumbers::setEnabled('wave', $enabled);
    }

    /** The limits the wallet reads, saved on the studio's settings. A null keeps the saved or default number. */
    protected function setCaps(?int $maxSingleWin, ?int $maxNetDaily): void
    {
        WaveSettings::save(['caps' => array_filter([
            'max_single_win' => $maxSingleWin,
            'max_net_win_per_day' => $maxNetDaily,
        ], fn ($v) => $v !== null)]);
    }

    /** The limits of the whole studio, saved on its settings. */
    protected function setStudio(array $caps): void
    {
        WaveSettings::save(['caps' => $caps]);
    }

    /** Clears the full hold and the record of its last lift, so a test never hands them to the next one. */
    protected function forgetFullHold(): void
    {
        $document = new \ReflectionMethod(WaveSettings::class, 'document');
        $store = new \ReflectionMethod(WaveSettings::class, 'store');
        $doc = $document->invoke(null);
        unset($doc['full_hold'], $doc['full_hold_lifted']);
        $store->invoke(null, $doc);
    }

    /** @var int[] */
    private array $userIds = [];

    private bool $createdWaveStudio = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->plantGamesNotifications();
        $this->setProjectEnabled(true);
        // Generous by default, so a test about something else never trips a limit.
        $this->setCaps(1_000_000, 1_000_000);
        // Clears the settings an earlier test saved on the studio.
        $this->setStudio(array_intersect_key(WaveSettings::DEFAULT_CAPS, array_flip(['studio_hold_hour', 'studio_block_hour', 'studio_hold_day', 'studio_block_day'])));
        WaveSettings::save(['enforce_source' => true, 'allowed_ips' => self::PROVIDER_IP, 'body_secret_clear' => true]);
        $this->fromIp(self::PROVIDER_IP);
        $this->forgetFullHold();
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table(self::T_FLOWS)->whereIn('user_id', $this->userIds)->delete();
            DB::table(self::T_SESSIONS)->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        if ($this->createdWaveStudio) {
            DB::table(self::T_STUDIOS)->where('provider_code', 'wave')->delete();
        }
        parent::tearDown();
    }

    protected function fromIp(string $ip): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    protected function player(int $coins = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);
        $this->userIds[] = $u->id;

        return $u;
    }

    protected function coins(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    // Wire helpers, on the bare root path the provider calls.

    protected function userInfo(?string $token, string $path = self::PATH_USER_INFO)
    {
        return $this->getJson($path, $token === null ? [] : ['Authorization' => 'Bearer ' . $token]);
    }

    protected function submit(?string $token, array $body, string $path = self::PATH_SUBMIT)
    {
        return $this->postJson($path, $body, $token === null ? [] : ['Authorization' => 'Bearer ' . $token]);
    }

    protected function bet(string $token, int $amount)
    {
        return $this->submit($token, ['betAmount' => $amount, 'type' => 1]);
    }

    protected function win(string $token, int $amount)
    {
        return $this->submit($token, ['betAmount' => $amount, 'type' => 2]);
    }

    // Ledger helpers.

    /** @return int how many wave_flows rows of this user have this status (optionally one type). */
    protected function flowCount(User $u, string $status, ?int $type = null): int
    {
        $q = DB::table(self::T_FLOWS)->where('user_id', $u->id)->where('status', $status);
        if ($type !== null) {
            $q->where('type', $type);
        }

        return $q->count();
    }

    /** The sum of the amounts of this user's flow lines with this status and type. */
    protected function flowSum(User $u, string $status, int $type): int
    {
        return (int) DB::table(self::T_FLOWS)
            ->where('user_id', $u->id)->where('status', $status)->where('type', $type)->sum('amount');
    }

    // JWT helpers, written by hand to build tokens the server must refuse.

    protected static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    protected static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'));
    }

    /** @return array{0:array,1:array,2:string} header, claims, signature of an issued token */
    protected function parts(string $jwt): array
    {
        [$h, $p, $s] = explode('.', $jwt);

        return [json_decode(self::unb64($h), true), json_decode(self::unb64($p), true), $s];
    }

    protected function forge(array $claims, string $secret, string $alg = 'HS256'): string
    {
        $h = self::b64(json_encode(['typ' => 'JWT', 'alg' => $alg]));
        $p = self::b64(json_encode($claims));
        $sig = $alg === 'none' ? '' : self::b64(hash_hmac('sha256', "$h.$p", $secret, true));

        return "$h.$p.$sig";
    }

    /** The issued token's own claims, signed again with another secret. */
    protected function reSigned(string $issued, array $override = [], string $secret = 'attacker-secret', string $alg = 'HS256'): string
    {
        [, $claims] = $this->parts($issued);

        return $this->forge(array_merge($claims, $override), $secret, $alg);
    }

    /** The issued token with its payload swapped and the ORIGINAL signature kept. */
    protected function payloadSwapped(string $issued, array $override): string
    {
        [$h, , $s] = explode('.', $issued);
        [, $claims] = $this->parts($issued);

        return $h . '.' . self::b64(json_encode(array_merge($claims, $override))) . '.' . $s;
    }
}
