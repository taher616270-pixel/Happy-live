<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Classes\AppSetting;
use App\Helpers\CacheHelper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * 2026_11_11_000500_remove_the_last_unread_colour_rows: the three rows the landing page used to paint with (the page now wears the palette) and
 * the two colour-version rows of the settings TABLE (the phones compare the number in the settings FILE) go. Exact names: a row that only
 * starts with one of them, and every other key, stays; the file is not touched.
 */
final class RemoveTheLastUnreadColourRowsTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    private const GONE = ['app_primary_color', 'text_header_color', 'background_color', 'colors_updated_at', 'color_setting_updated_at'];

    private const KEPT = ['palette_primary', 'app_primary_color_grad', 'text_header_color_grad', 'ground_updated_at', 'colors_updated_at_note', 'some_feature_note'];

    private const NUMBER = 1793280987;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles((string) json_encode(['colors_updated_at' => self::NUMBER, 'color_setting_updated_at' => self::NUMBER, 'android_current_version' => 77]));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function holdRow(string $key, string $value = '#123456'): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function migrate(string $pattern = '*_remove_the_last_unread_colour_rows.php'): void
    {
        $files = glob(database_path('migrations/' . $pattern)) ?: [];
        $this->assertCount(1, $files, $pattern);
        (require $files[0])->up();
        $this->app->forgetInstance(AppSetting::class);
    }

    private function cachedAmong(array $keys): int
    {
        return CacheHelper::cacheSettings()->whereIn('key', $keys)->count();
    }

    public function test_the_five_rows_go_and_every_other_row_stays(): void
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
        $this->assertEqualsCanonicalizing(self::KEPT, DB::table('settings')->whereIn('key', self::KEPT)->pluck('key')->all(), 'a name that only starts with one of them is another key');
        $this->assertSame(count(self::KEPT), $this->cachedAmong($all), 'the cached copy follows the table');
    }

    public function test_the_settings_file_the_phones_read_is_not_touched(): void
    {
        foreach (self::GONE as $key) {
            $this->holdRow($key, (string) self::NUMBER);
        }
        $before = (string) file_get_contents(AppSetting::dataPath());

        $this->migrate();

        $this->assertSame($before, (string) file_get_contents(AppSetting::dataPath()), 'not one byte of the file moved');
        $answer = $this->getJson('/api/colors')->assertOk()->json('data.palette.version');
        $this->assertSame((string) self::NUMBER, $answer, 'the colours answer still carries the number of the file');
        $told = $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50', 'colors_updated_time' => self::NUMBER - 1, 'color_time' => self::NUMBER - 1])
            ->assertOk()->json('cache_update');
        $this->assertTrue($told['colors'] && $told['color_time'], 'a phone that holds an older number is still told to fetch');
    }

    public function test_after_the_colour_migrations_in_order_the_number_is_in_the_file_and_in_no_row(): void
    {
        DB::table('settings')->whereIn('key', self::GONE)->delete();

        $this->migrate('2026_11_11_000000_reduce_panel_colors_to_six.php');
        $this->migrate('*_publish_the_colours_version.php');
        $this->assertNotNull(DB::table('settings')->where('key', 'colors_updated_at')->value('value'), 'the earlier migrations did write the table copy');
        $published = (int) json_decode((string) file_get_contents(AppSetting::dataPath()), true)['colors_updated_at'];

        $this->migrate();

        $this->assertSame([], DB::table('settings')->whereIn('key', self::GONE)->pluck('key')->all());
        $this->assertSame($published, (int) json_decode((string) file_get_contents(AppSetting::dataPath()), true)['colors_updated_at']);
        $this->assertGreaterThan(self::NUMBER, $published);
    }
}
