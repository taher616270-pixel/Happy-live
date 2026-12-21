<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Studios;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The line of a studio in f_games_utd__studios: its number (given once, in the order of switching on, never changed
 * or reused), its switch and its encrypted settings. The only class that reads and writes that table.
 */
final class StudioNumbers
{
    public static function row(string $code): ?object
    {
        return DB::table('f_games_utd__studios')->where('provider_code', $code)->first();
    }

    public static function number(string $code): ?int
    {
        $row = self::row($code);

        return $row === null ? null : (int) $row->number;
    }

    public static function enabled(string $code): bool
    {
        $row = self::row($code);

        return $row !== null && (int) $row->enabled === 1;
    }

    /** Gives the studio its number the first time it is switched on, and returns it. */
    public static function activate(string $code): int
    {
        return DB::transaction(function () use ($code): int {
            $row = DB::table('f_games_utd__studios')->where('provider_code', $code)->lockForUpdate()->first();
            if ($row !== null && $row->number !== null) {
                return (int) $row->number;
            }
            $number = (int) DB::table('f_games_utd__studios')->max('number') + 1;
            if ($row === null) {
                DB::table('f_games_utd__studios')->insert([
                    'provider_code' => $code, 'number' => $number, 'enabled' => false,
                    'activated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('f_games_utd__studios')->where('provider_code', $code)->update(['number' => $number, 'activated_at' => now(), 'updated_at' => now()]);
            }

            return $number;
        });
    }

    /** The switch of a studio that keeps its state in this table; the number is given at the first opening. */
    public static function setEnabled(string $code, bool $open): void
    {
        if ($open) {
            self::activate($code);
        }
        DB::table('f_games_utd__studios')->where('provider_code', $code)->update(['enabled' => $open, 'updated_at' => now()]);
        self::forgetState($code);
    }

    /**
     * How long the answer "are the switch, the key and the source check in place?" is cached, and its key. Every
     * change of the row clears it.
     */
    public const STATE_SECONDS = 30;

    public static function stateKey(string $code): string
    {
        return 'games_utd:studio_state:v2:' . $code;
    }

    public static function forgetState(string $code): void
    {
        Cache::forget(self::stateKey($code));
    }

    public static function settingsDocument(string $code): ?string
    {
        $row = self::row($code);

        return $row === null ? null : ($row->settings ?: null);
    }

    public static function saveSettingsDocument(string $code, string $encrypted): void
    {
        if (self::row($code) === null) {
            DB::table('f_games_utd__studios')->insert(['provider_code' => $code, 'number' => null, 'enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('f_games_utd__studios')->where('provider_code', $code)->update(['settings' => $encrypted, 'updated_at' => now()]);
        self::forgetState($code);
    }
}
