<?php

namespace Tests\Unit\Services;

use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * SettingsService::set() replaces
 * the hand-rolled `Setting::updateOrCreate(...); Cache::forget($key);
 * Cache::put($key, $value[, $ttl]);` block duplicated across 15 controllers.
 *
 * It changed set()'s own cache-invalidation
 * contract: it no longer forgets-then-primes the cache slot itself. Setting::
 * updateOrCreate() alone is enough — SettingObserver::saved() (fired by that
 * same call) forgets both the bare key and its namespaced settingCacheKey()
 * slot. Priming was the risk (a bare Cache::put() with no
 * TTL plants a value that survives forever) — forgetting is correct, because
 * the next read recomputes via SettingsService::getSettingValue()'s own
 * Cache::rememberForever() wrapper, never a raw Cache::get(). These three
 * tests still asserted the OLD prime-on-write contract after the
 * implementation changed without updating them — this class's own docblock said so
 * until this fix too. Reading through the service (not raw Cache::get())
 * is what SettingsService::set()'s docblock points every real
 * caller at.
 *
 * Writes real settings rows (like the controllers it replaces), so it uses an
 * invented key and cleans up in finally, the same discipline as
 * SettingCacheProbeTest.
 */
class SettingsServiceTest extends TestCase
{
    private function service(): SettingsService
    {
        return $this->app->make(SettingsService::class);
    }

    public function test_set_persists_the_row_and_forgets_the_stale_cache_slot(): void
    {
        $key = 'zz_settings_service_' . uniqid();

        try {
            $this->service()->set($key, 'first-value');

            $this->assertSame('first-value', Setting::where('key', $key)->value('value'));
            // Set() forgets, it does not prime — SettingObserver::saved()
            // already forgot this slot, so a raw cache read is empty until the
            // next SettingsService::get()/getSettingValue() recomputes it.
            $this->assertNull(Cache::get($key), 'set() must not prime the cache slot itself (SettingObserver owns invalidation)');
            $this->assertSame('first-value', $this->service()->get($key), 'the service read path must still see the fresh value');
        } finally {
            Setting::where('key', $key)->delete();
            Cache::forget($key);
        }
    }

}
