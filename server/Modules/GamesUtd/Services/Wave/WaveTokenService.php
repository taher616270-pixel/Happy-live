<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Services\Wave;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\Wave\WaveJwt;
use Modules\GamesUtd\Support\Wave\WaveSession;
use Modules\GamesUtd\Support\Wave\WaveSettings;

/**
 * The game tokens of the second studio: made, renewed and closed here. A token is a signed document (WaveJwt) tied to
 * one session line of (player, game, environment) and is good only while that line is open. Launching the game again
 * gives the line a new id, so the old token stops working.
 */
final class WaveTokenService
{
    /**
     * @return array{token:string,expires_at:int,session_id:int}
     */
    public function issue(int $userId, string $gameId, string $env, ?int $appTokenId = null): array
    {
        if (! in_array($env, ['test', 'prod'], true)) {
            throw new \InvalidArgumentException('The environment is test or prod.');
        }
        $jti = bin2hex(random_bytes(16));
        $expires = now()->addMinutes(WaveSettings::TOKEN_MINUTES)->getTimestamp();
        $id = $this->upsertSession($userId, $gameId, $env, $jti, $expires, $appTokenId);

        $token = WaveJwt::sign([
            'sub' => (string) $userId,
            'aud' => WaveJwt::AUDIENCE,
            'iat' => now()->getTimestamp(),
            'exp' => $expires,
            'jti' => $jti,
        ], WaveSettings::secret());

        return ['token' => $token, 'expires_at' => $expires, 'session_id' => $id];
    }

    /** A new token for the same pair: the old one ends, the new one lives the full time. */
    public function renew(WaveSession $session): array
    {
        return $this->issue($session->userId, $session->gameId, $session->env, $session->appTokenId);
    }

    /**
     * The session of a token, or null. The signature, audience and expiry must hold, and the line must be open, not
     * expired, of the same player and of the environment this server plays now.
     */
    public function resolve(string $token): ?WaveSession
    {
        $claims = WaveJwt::verify($token, WaveSettings::secret(), now()->getTimestamp());
        if ($claims === null) {
            return null;
        }

        $row = DB::table('f_games_utd__wave_sessions')->where('jti', $claims['jti'])->first();
        if ($row === null || $row->closed_at !== null
            || (int) $row->user_id !== (int) $claims['sub']
            || $row->env !== WaveSettings::env()
            || \Illuminate\Support\Carbon::parse((string) $row->expires_at)->getTimestamp() <= now()->getTimestamp()) {
            return null;
        }

        // The game ends with the app session that opened it.
        if ($row->app_token_id !== null && ! DB::table('personal_access_tokens')->where('id', (int) $row->app_token_id)->exists()) {
            $this->closeForUser((int) $row->user_id);

            return null;
        }

        return new WaveSession((int) $row->id, (int) $row->user_id, (string) $row->game_id, (string) $row->env, $row->app_token_id === null ? null : (int) $row->app_token_id);
    }

    public function close(int $sessionId): void
    {
        DB::table('f_games_utd__wave_sessions')->where('id', $sessionId)->whereNull('closed_at')->update(['closed_at' => now(), 'updated_at' => now()]);
    }

    public function closeForUser(int $userId): void
    {
        DB::table('f_games_utd__wave_sessions')->where('user_id', $userId)->whereNull('closed_at')->update(['closed_at' => now(), 'updated_at' => now()]);
    }

    /** Closes every session, when the studio is stopped. */
    public function closeAll(): int
    {
        return DB::table('f_games_utd__wave_sessions')->whereNull('closed_at')->update(['closed_at' => now(), 'updated_at' => now()]);
    }

    private function upsertSession(int $userId, string $gameId, string $env, string $jti, int $expires, ?int $appTokenId): int
    {
        $attempt = function () use ($userId, $gameId, $env, $jti, $expires, $appTokenId): int {
            return DB::transaction(function () use ($userId, $gameId, $env, $jti, $expires, $appTokenId): int {
                $row = DB::table('f_games_utd__wave_sessions')
                    ->where('user_id', $userId)->where('game_id', $gameId)->where('env', $env)->lockForUpdate()->first();
                $values = ['jti' => $jti, 'expires_at' => \Illuminate\Support\Carbon::createFromTimestamp($expires)->toDateTimeString(), 'closed_at' => null, 'app_token_id' => $appTokenId, 'updated_at' => now()];
                if ($row !== null) {
                    DB::table('f_games_utd__wave_sessions')->where('id', $row->id)->update($values);

                    return (int) $row->id;
                }

                return (int) DB::table('f_games_utd__wave_sessions')->insertGetId(
                    $values + ['user_id' => $userId, 'game_id' => $gameId, 'env' => $env, 'created_at' => now()]
                );
            });
        };

        try {
            return $attempt();
        } catch (QueryException) {
            // Two launches of the same pair at once: the second finds the first one's line and renews it.
            return $attempt();
        }
    }
}
