<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\CacheHelper;
use App\Models\Setting;
use App\Providers\AppServiceProvider;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Illuminate\Support\Facades\Cache;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;

/**
 * A cache is a fast copy of something permanent. When it becomes the only copy,
 * flushing it silently changes what the application decides.
 *
 * This guards the class, not one instance: every literal cache key that is READ
 * with Cache::get()/has() must have a permanent source behind it - either a
 * remember()/rememberForever() somewhere that rebuilds it from the database, or
 * a write in AppServiceProvider::setupAppSettings(), which boot() runs on every
 * request and which therefore restores the key before any reader sees the hole.
 *
 * Where this came from, and the correction
 * ----------------------------------------
 * `host_agency` gates 147 admin/country/region routes through
 * Modules\AgencyApp\Http\Middleware\WebAgencyFeatureEnable, which reads a bare
 * Cache::get('host_agency') and abort(403)s on anything falsy. That looks
 * exactly like a cache-as-source-of-truth bug, and it was reported as one -
 * "every deploy takes 147 routes down until an admin re-saves the features
 * page".
 *
 * That was wrong. Measured with two processes, one clearing the cache and a
 * second booting fresh with no admin action at all:
 *
 *     php artisan cache:clear
 *     php artisan tinker --execute="var_dump(Cache::get('host_agency'));"
 *     => string(1) "1"
 *
 * because AppServiceProvider::boot() calls setupAppSettings() on every request,
 * which reads CacheHelper::cacheSettings() (rememberForever over the `settings`
 * table) and re-puts the key. The permanent source is settings.host_agency and
 * the flag self-heals. The 403 that started the investigation was a harness
 * artifact: RegressionTestCase::setUp() flushes the cache AFTER the application has
 * booted, so nothing re-runs the provider inside a single test.
 *
 * test_host_agency_is_repopulated_from_the_settings_table locks that in, so the
 * non-bug is not "fixed" into a real behaviour change later.
 *
 * The same measurement on the sibling key did NOT come back: hours_days (the
 * "did this host stream enough hours today" salary threshold) was read raw as
 * `Cache::get('hours_days') ?? 2` in five places, with nothing repopulating it
 * at boot - a fresh cache/worker restart silently used the hard-coded 2h
 * default instead of settings.hours_days (two clients both configured 1h).
 * Fixed 2026-09-02 by switching all five reads to
 * Common::getSettingValue('hours_days'), the same rememberForever read-through
 * every other single-key setting in this codebase uses (and the one
 * AgencySettingsController::index() already used to render the value). See
 * HoursDaysSalaryMiscalculationTest for the reproduction and the fix proof.
 */
class CacheGateHasPermanentSourceTest extends RegressionTestCase
{
    /**
     * Keys read from the cache with no permanent source, and why each is
     * tolerated for now. Anything NOT on this list must be backed; anything on
     * it is meant to leave it.
     */
    private const KNOWN_UNBACKED = [
        // API cache-buster version string for the home carousels, read with an
        // explicit '0' default (Api/V1/HomeCarouselController:34). Losing it
        // costs one extra client refetch; it cannot produce a wrong decision.
        'home_carousels_ver',

        // Read only by App\Http\Middleware\RateLimitingMiddleware, whose Kernel
        // alias is commented out (app/Http/Kernel.php:113): registered on no
        // route, and nothing writes the key.
        'cach-data-mystore-',

        // Every occurrence is inside a comment (ChargeAction, ChargeAction2,
        // WithdrawalSettingsController, SettingsController) describing the
        // retired charges-settings keys.
        'shipping_coins',

        // `ban_room_scoped_<user id>`: the rooms carrying a room-scoped engine ban for a user, read by
        // BanEnforcer::reapplyRoomBans after an account unban. The permanent source is the entered_rooms
        // table (rooms he entered in the last hour, the ones a live media token can still rejoin), which
        // the same method reads and merges with this key. A flush loses nothing: tested by
        // BanEnforcerAttacksTest::test_q1_a_flushed_cache_does_not_lose_the_room_entry_ban_to_put_back.
        'ban_room_scoped_',
        // The permission cache's version (App\Traits\AdminTraits\HasPermissions::PERMISSION_CACHE_VERSION_KEY), bumped by the
        // migrations that move grants (cc172cd8cf and the Bd ones, 11-12). A flush drops the cached permissions with it, so a lost
        // version reads nothing stale: it is a cache-buster like home_carousels_ver, not a decision.
        'admin_perm_cache_version',
    ];

    // ---- the class guard ---------------------------------------------------

    public function test_every_cache_gate_has_a_permanent_source(): void
    {
        $reads  = $this->literalCacheKeys('/Cache::(?:get|has)\(\s*[\'"]([a-zA-Z0-9_.-]+)[\'"]/');
        $backed = $this->literalCacheKeys('/Cache::(?:remember|rememberForever)\(\s*[\'"]([a-zA-Z0-9_.-]+)[\'"]/');
        $atBoot = $this->keysWrittenOnEveryBoot();

        $offenders = [];

        foreach ($reads as $key => $files) {
            if (isset($backed[$key]) || in_array($key, $atBoot, true) || in_array($key, self::KNOWN_UNBACKED, true)) {
                continue;
            }

            $offenders[$key] = implode(', ', $files);
        }

        $detail = '';
        foreach ($offenders as $key => $files) {
            $detail .= "\n  " . $key . '  read in: ' . $files;
        }

        $this->assertSame(
            [],
            $offenders,
            'These cache keys are READ but nothing rebuilds them from a permanent source:' . $detail
            . "\n\nA cache is a fast copy of something permanent. Give the key a "
            . 'remember()/rememberForever() that rebuilds it from the database at the point of use, '
            . 'or write it in AppServiceProvider::setupAppSettings() so boot() restores it on every '
            . 'request. Otherwise a Redis flush quietly changes what this code decides, and nothing '
            . 'anywhere reports it.'
        );
    }

    // ---- the correction, locked in ----------------------------------------

    /**
     * Asserted in two halves because the harness cannot re-boot mid-test: the
     * read-through is exercised for real, and the boot-time re-put is asserted
     * against the provider's own source.
     */
    public function test_host_agency_is_repopulated_from_the_settings_table(): void
    {
        Setting::updateOrCreate(['key' => 'host_agency'], ['value' => '1']);

        Cache::forget('all_settings');
        Cache::forget('host_agency');

        $settings = CacheHelper::cacheSettings();
        $settings = is_array($settings) ? $settings : $settings->pluck('value', 'key')->toArray();

        $this->assertArrayHasKey(
            'host_agency',
            $settings,
            'CacheHelper::cacheSettings() no longer rebuilds host_agency from the settings table. '
            . 'That read-through is the only reason the 147 routes behind WebAgencyFeatureEnable '
            . 'survive a cache flush.'
        );

        $this->assertContains(
            'host_agency',
            $this->keysWrittenOnEveryBoot(),
            'AgencyAppServiceProvider::refreshHostAgencySwitch() no longer re-puts host_agency. '
            . 'WebAgencyFeatureEnable reads that key raw and abort(403)s on anything falsy, so '
            . 'without the boot-time re-put every admin, country and region agency route goes 403 '
            . 'after a cache flush until an admin re-saves the App Features page.'
        );
        // the re-put left the base with the feature (12337e3674, 10-28): the agencies' provider does it on every boot
        $this->assertStringContainsString(
            'refreshHostAgencySwitch',
            $this->methodSource(AgencyAppServiceProvider::class, 'boot'),
            'AgencyAppServiceProvider::boot() no longer calls refreshHostAgencySwitch(), so nothing restores '
            . 'host_agency after a cache flush.'
        );
    }

    // ---- helpers -----------------------------------------------------------

    /** key => list of files, for every literal key matched by $pattern. */
    private function literalCacheKeys(string $pattern): array
    {
        $found = [];

        foreach ($this->sourceFiles() as $file) {
            if (preg_match_all($pattern, file_get_contents($file), $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $short = ltrim(strtr($file, [chr(92) => '/']), './');

                    $found[$match[1]][$short] = $short;
                }
            }
        }

        return array_map('array_values', $found);
    }

    /**
     * Keys re-put on every request by AppServiceProvider::setupAppSettings(), and host_agency by the agencies' provider
     * (AgencyAppServiceProvider::refreshHostAgencySwitch(), called from its boot()) since 12337e3674 moved it out of the base.
     * boot() runs it behind a Schema::hasTable('settings') check, so anything
     * written there is restored before a reader can see the hole.
     */
    private function keysWrittenOnEveryBoot(): array
    {
        $body = $this->methodSource(AppServiceProvider::class, 'setupAppSettings')
            . $this->methodSource(AgencyAppServiceProvider::class, 'refreshHostAgencySwitch');

        preg_match_all('/Cache::put\(\s*[\'"]([a-zA-Z0-9_.-]+)[\'"]/', $body, $matches);

        return array_values(array_unique($matches[1]));
    }

    private function methodSource(string $class, string $method): string
    {
        $reflection = new ReflectionMethod($class, $method);

        $lines = file((new ReflectionClass($class))->getFileName());

        return implode('', array_slice(
            $lines,
            $reflection->getStartLine() - 1,
            $reflection->getEndLine() - $reflection->getStartLine() + 1
        ));
    }

    /** @return string[] */
    private function sourceFiles(): array
    {
        static $files = null;

        if ($files !== null) {
            return $files;
        }

        $files = [];

        foreach ([base_path('app'), base_path('Modules')] as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $walker = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($walker as $file) {
                // a test reads a key to assert on it, it gates nothing: since the tests moved into their modules (71d43b3fe8, 10-26)
                // the walk met them under Modules/*/Tests
                $path = strtr($file->getPathname(), [chr(92) => '/']);
                if ($file->isFile() && $file->getExtension() === 'php' && ! str_contains($path, '/Tests/')) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }
}
