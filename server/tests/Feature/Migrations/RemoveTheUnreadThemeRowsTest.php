<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Helpers\CacheHelper;
use Database\Seeders\BrandIdentityDefaultsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 2026_11_11_000400_remove_the_unread_theme_rows: the settings rows nothing reads (the five panel-theme fallbacks the install seeder planted, and
 * the old background picture / ramp / dark switch) go. The rows the landing page still reads stay, and so do the six colours and every other key.
 */
final class RemoveTheUnreadThemeRowsTest extends TestCase
{
    use DatabaseTransactions;

    private const GONE = [
        'primary_color', 'secondary_color', 'panel_text_color', 'box_background_color', 'table_background_color',
        'app_background', 'background_type', 'gradient_1', 'gradient_2', 'gradient_3', 'dark_mode',
    ];

    private const KEPT = ['palette_light_primary', 'palette_dark_background', 'app_primary_color', 'text_header_color', 'background_color', 'some_feature_note'];

    private function holdRow(string $key): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => '#123456', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function migrate(): void
    {
        $files = glob(database_path('migrations/*_remove_the_unread_theme_rows.php')) ?: [];
        $this->assertCount(1, $files, 'the migration is not there');
        (require $files[0])->up();
    }

    private function cachedAmong(array $keys): int
    {
        return CacheHelper::cacheSettings()->whereIn('key', $keys)->count();
    }

    public function test_the_unread_rows_go_and_every_other_row_stays(): void
    {
        $all = array_merge(self::GONE, self::KEPT);
        foreach ($all as $key) {
            $this->holdRow($key);
        }
        Cache::forget('all_settings');
        $this->assertSame(count($all), $this->cachedAmong($all), 'the cache holds the rows as they were');

        $this->migrate();
        $this->migrate();

        $this->assertSame([], DB::table('settings')->whereIn('key', self::GONE)->pluck('key')->all());
        $this->assertEqualsCanonicalizing(self::KEPT, DB::table('settings')->whereIn('key', self::KEPT)->pluck('key')->all());
        $this->assertSame(count(self::KEPT), $this->cachedAmong($all), 'the cached copy follows the table');
    }

    public function test_the_settings_observer_lists_no_row_this_migration_removes(): void
    {
        $listed = (new \ReflectionMethod(\App\Observers\SettingObserver::class, 'themeKeys'))->invoke(new \App\Observers\SettingObserver());

        $this->assertSame([], array_values(array_intersect(self::GONE, $listed)), 'a row that is removed has no cache to flush on every settings save');
    }

    public function test_the_install_seeder_no_longer_plants_the_five_panel_theme_rows(): void
    {
        DB::table('settings')->whereIn('key', self::GONE)->delete();

        (new BrandIdentityDefaultsSeeder())->run();

        $this->assertSame([], DB::table('settings')->whereIn('key', self::GONE)->pluck('key')->all(), 'a fresh install starts with rows nothing reads');
    }
}
