<?php

namespace App\Services;

use App\Models\Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use App\Support\SchemaProbe;

/**
 * Extracted from App\Helpers\Common.
 * Verbatim move — the `configs` table read cluster (all_configs cache), kept
 * separate from App\Services\ConfigService (a different, instance/repository
 * based reader of the same table used elsewhere) to avoid changing that
 * class's existing contract.
 */
class AppConfigService
{
    public static function getConf($key)
    {
        $configs = Cache::rememberForever('all_configs', function () {
            if (!SchemaProbe::hasTable('configs')) {
                return [];
            }
            return Config::query()->pluck('value', 'name')->toArray();
        });

        return $configs[$key] ?? null;
    }

    public static function getConfig($name = null)
    {
        if (!$name) {
            return '';
        }

        // Rebuild from DB on cache eviction (Octane restart / Redis flush)
        // instead of returning null silently. Mirrors getConf so both helpers
        // share the same authoritative all_configs cache (No-Default-Fallback).
        $configs = Cache::rememberForever('all_configs', function () {
            if (!SchemaProbe::hasTable('configs')) {
                return [];
            }
            return Config::query()->pluck('value', 'name')->toArray();
        });

        return $configs[$name] ?? null;
    }

    public static function getConfFromKey(array $keys)
    {
        // Read from the cached all_configs map instead of hitting the DB on
        // every request. The cache
        // is rebuilt from DB on eviction via rememberForever (see getConf).
        $configs = Cache::rememberForever('all_configs', function () {
            if (!SchemaProbe::hasTable('configs')) {
                return [];
            }
            return Config::query()->pluck('value', 'name')->toArray();
        });

        $confs = collect();
        foreach ($keys as $key) {
            if (array_key_exists($key, $configs)) {
                // Fluent supports BOTH property access ($item->name / $item->value,
                // used by feature controllers/ConfigController)
                // AND array access ($item['name'] / $item['value'], used by
                // legacy credential callers) — preserving the dual-access
                // contract the original Eloquent Config models exposed via
                // ArrayAccess. A plain (object) cast would break the array-access
                // caller with "Cannot use object of type stdClass as array".
                $confs->push(new \Illuminate\Support\Fluent(['name' => $key, 'value' => $configs[$key]]));
            }
        }

        // Always return a Collection (callers do $collection->where(...)). The
        // original Eloquent get() also returned a (possibly empty) Collection.
        return $confs;
    }
}
