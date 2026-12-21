<?php

namespace Modules\GamesUtd\Services;

use Modules\GamesUtd\Entities\GameProviderSetting;
use Illuminate\Support\Facades\Cache;

/** Reads and saves the settings of a games provider. */
class GameProviderSettingService
{
    /** Cached with no expiry: the row changes only on a panel save, and the observer clears the cache then. */
    public static function getByCode($code)
    {
        return Cache::rememberForever(
            'game_provider_' . $code,
            function () use ($code) {
                return GameProviderSetting::where('provider_code', $code)->first();
            }
        );
    }

    /**
     * Validates and saves one provider row from the panel form, then refreshes its cache. Returns the saved row, or
     * the redirect with the validation error. Callers check their own permission.
     *
     * @return GameProviderSetting|\Illuminate\Http\RedirectResponse
     */
    public static function save(\Illuminate\Http\Request $request)
    {
        $request->validate([
            'provider_code' => 'required|string|max:255',
            'provider_name' => 'nullable|string|max:255',
            'app_key'       => 'nullable|string|max:255',
            'active'        => 'nullable|boolean',
        ]);

        $attributes = [
            'provider_name' => $request->provider_name,
            'app_key'       => $request->app_key,
            'is_active'     => $request->active,
        ];

        // An older database may miss some columns of this table, or hold extra NOT NULL ones (`provider`, `key`,
        // `type`). Missing columns are dropped from the write and the extra ones are filled on INSERT, so a save
        // works on both.
        $table  = (new GameProviderSetting)->getTable();
        $hasCol = fn (string $c) => \App\Support\SchemaProbe::hasColumn($table, $c);

        foreach (array_keys($attributes) as $col) {
            if (! $hasCol($col)) {
                unset($attributes[$col]);
            }
        }

        if (! GameProviderSetting::where('provider_code', $request->provider_code)->exists()) {
            if ($hasCol('provider') && ! array_key_exists('provider', $attributes)) {
                $attributes['provider'] = $request->provider_code;
            }
            if ($hasCol('key') && ! array_key_exists('key', $attributes)) {
                $attributes['key'] = $request->provider_code;
            }
            if ($hasCol('type') && ! array_key_exists('type', $attributes)) {
                $attributes['type'] = 'game_provider';
            }
        }

        $gameSetting = GameProviderSetting::updateOrCreate(
            ['provider_code' => $request->provider_code],
            $attributes
        );

        // The first studio gets its number the first time it is switched on.
        if ($request->provider_code === \Modules\GamesUtd\Support\Studios\LeaderCcStudio::CODE && $gameSetting->is_active) {
            \Modules\GamesUtd\Support\Studios\StudioNumbers::activate($request->provider_code);
        }

        Cache::forget('game_provider_' . $request->provider_code);
        Cache::put('game_provider_' . $request->provider_code, $gameSetting, now()->addHours(2));

        return $gameSetting;
    }
}
