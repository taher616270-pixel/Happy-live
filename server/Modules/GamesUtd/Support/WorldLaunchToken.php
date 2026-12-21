<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use Illuminate\Support\Facades\DB;

/**
 * The token that proves the player to the world: 32 random bytes, of which only the sha256 is stored. It is
 * short-lived, replaced at every entry and checked against the database every time, so a removed token stops working
 * at once. It opens no API route.
 */
final class WorldLaunchToken
{
    public const MINUTES = 10;

    /** @return string the plain token: shown once, to the app that asked */
    public static function issue(int $userId, int $minutes = self::MINUTES): string
    {
        $plain = bin2hex(random_bytes(32));

        DB::transaction(function () use ($userId, $plain, $minutes) {
            DB::table('f_games_utd__world_launch_tokens')->where('user_id', $userId)->delete();
            DB::table('f_games_utd__world_launch_tokens')->insert([
                'user_id' => $userId,
                'token_hash' => self::hash($plain),
                'expires_at' => now()->addMinutes(max(1, $minutes)),
                'created_at' => now(),
            ]);
        });

        return $plain;
    }

    /**
     * Whether [$plain] is the live token of player [$userId]. With [$ignoreExpiry] an expired token that still exists
     * counts; a replaced or unknown one never does.
     */
    public static function valid(string $plain, int $userId, bool $ignoreExpiry = false): bool
    {
        if ($plain === '' || ! ctype_xdigit($plain) || strlen($plain) !== 64) {
            return false;
        }

        $q = DB::table('f_games_utd__world_launch_tokens')->where('token_hash', self::hash($plain))->where('user_id', $userId);
        if (! $ignoreExpiry) {
            $q->where('expires_at', '>', now());
        }

        return $q->exists();
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
