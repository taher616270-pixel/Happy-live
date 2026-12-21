<?php
namespace App\Helpers;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CacheHelper{
    public static function put($key,$value){
        if (config ('app.cache') == 'enabled'){
            Cache::put ($key,$value);
        }
    }

    public static function get($key,$repo){
        if (config ('app.cache') == 'enabled'){
            if (Cache::has ($key)){
                $data = Cache::get ($key);
            }else{
                $data = $repo->all();
                Cache::put ($key,$data);
            }
        }else{
            $data = $repo->all();
        }
        return $data;
    }

    public static function forget($key){
        Cache::forget ($key);
    }

    public static function cacheSettings()
    {
        // Do not permanently cache the pre-migration empty result: a later
        // migration may create settings while this worker/process is alive.
        // Clear the empty result cached by older builds before the settings table was repaired.
        $cachedSettings = Cache::get('all_settings');
        if (($cachedSettings instanceof \Illuminate\Support\Collection && $cachedSettings->isEmpty())
            || (is_array($cachedSettings) && $cachedSettings === [])) {
            Cache::forget('all_settings');
        }

        try {
            if (!\App\Support\SchemaProbe::hasTable('settings')) {
                Cache::forget('all_settings');

                return collect();
            }

            return Cache::rememberForever('all_settings', function () {
                try {
                    return Setting::select(['value', 'key'])->get();
                } catch (\Throwable $e) {
                    if (!\App\Support\Database\MissingTable::matches($e, 'settings')) {
                        throw $e;
                    }

                    Cache::forget('all_settings');

                    return collect();
                }
            });
        } catch (\Throwable $e) {
            if (!\App\Support\Database\MissingTable::matches($e, 'settings')) {
                throw $e;
            }

            Cache::forget('all_settings');

            return collect();
        }
    }

    public static function cacheConfig()
    {
        return cache()->rememberForever('all_configs', function () {
            if (!\App\Support\SchemaProbe::hasTable('configs')) {
                return [];
            }
            return DB::table('configs')->pluck('value', 'name')->toArray();
        });
    }
}
