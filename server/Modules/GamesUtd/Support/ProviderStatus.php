<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GamesUtd\Entities\GameProviderSetting;

/** What the provider's card shows, and the games line of the appgo:watch-disk report. No secret. */
final class ProviderStatus
{
    /** @return array{is_active:bool,app_key_saved:bool}|null the two form facts of the utd provider row; null = no row */
    public static function utdProvider(): ?array
    {
        $row = GameProviderSetting::where('provider_code', 'utd')->first();

        return $row === null ? null : ['is_active' => (int) $row->is_active === 1, 'app_key_saved' => ! empty($row->app_key)];
    }

    /**
     * The active providers that hold a key. Counted in PHP, because the key is encrypted and SQL cannot tell an empty
     * one.
     */
    public static function activeWithKeyCount(): int
    {
        return GameProviderSetting::where('is_active', true)
            ->get()
            ->filter(fn ($p) => trim((string) $p->app_key) !== '')
            ->count();
    }

    /**
     * Reports a games catalogue with no active provider. It reads the table, not the cached row: the cache can hide a
     * missing row until it is cleared, and then every callback answers 4005.
     *
     * @return list<array{problem:bool,line:string}>
     */
    public static function watchRows(): array
    {
        if (! Schema::hasTable('all_games') || ! Schema::hasTable('game_provider_settings')) {
            return [];
        }

        $games = (int) DB::table('all_games')->count();
        if ($games === 0) {
            return [['problem' => false, 'line' => __('games_utd::api.report_no_games')]];
        }

        $providers = self::activeWithKeyCount();

        return $providers === 0
            ? [['problem' => true, 'line' => __('games_utd::api.report_no_provider', ['games' => $games])]]
            : [['problem' => false, 'line' => __('games_utd::api.report_ready', ['games' => $games, 'providers' => $providers])]];
    }
}
