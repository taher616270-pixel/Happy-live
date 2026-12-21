<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Classes\AppSetting;
use App\Helpers\CacheHelper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * appgo-test, 11-04: the migration that cut the panel's colours to six moved the colours version in the settings TABLE. The version a phone
 * compares (app-check's cache_update.colors and color_time, the palette.version of GET colors) is read from the settings FILE, which stayed on
 * its 10-29 number, so no phone that had fetched the old colours was told to fetch the six (app-check with the old number answered
 * colors=false). The migration that publishes the version moves it in the file, the way a save in the panel does.
 *
 * Every case starts from the shape the fault left: the real 11-03 migration is run, not a row written by hand.
 */
class ColoursVersionReachesThePhonesTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    /** the number a phone kept the day it fetched the old colours (appgo-test: 2026-10-29) */
    private const OLD = 1793280987;

    private const REDUCE = '2026_11_11_000000_reduce_panel_colors_to_six.php';
    private const PUBLISH = '*_publish_the_colours_version.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles((string) json_encode(['colors_updated_at' => self::OLD, 'color_setting_updated_at' => self::OLD, 'android_current_version' => 77]));
        DB::table('settings')->whereIn('key', ['colors_updated_at', 'color_setting_updated_at'])->delete();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** a migration is another process: the application reads the file afresh on its next request */
    private function migrate(string $pattern, bool $required = true): void
    {
        $files = glob(database_path('migrations/' . $pattern)) ?: [];
        if ($files === [] && ! $required) {
            return;
        }
        $this->assertNotSame([], $files, $pattern);
        (require $files[0])->up();
        $this->app->forgetInstance(AppSetting::class);
    }

    /** @return array<string, mixed> the settings file as it is on disk */
    private function file(): array
    {
        return json_decode((string) file_get_contents(AppSetting::dataPath()), true, 512, JSON_THROW_ON_ERROR);
    }

    private function row(string $key): ?string
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? null : (string) $value;
    }

    private function holdRow(string $key, int $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, bool> what app-check answers a phone that holds this number */
    private function told(int $phoneHolds): array
    {
        $answer = $this->postJson('api/config/app-check', [
            'OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50', 'colors_updated_time' => $phoneHolds, 'color_time' => $phoneHolds,
        ])->assertOk()->json('cache_update');

        return ['colors' => $answer['colors'], 'color_time' => $answer['color_time']];
    }

    public function test_a_phone_holding_the_old_number_is_told_to_fetch_the_colours_after_the_migrations(): void
    {
        $this->migrate(self::REDUCE);
        $this->assertGreaterThan(self::OLD, (int) $this->row('colors_updated_at'));
        $this->assertSame(self::OLD, $this->file()['colors_updated_at'], 'nothing moved the file the phones read');
        $this->assertSame(['colors' => false, 'color_time' => false], $this->told(self::OLD), 'the fault, reproduced: the table moved and no phone is told');

        // on the code before the fix there is no such migration: what follows is then the fault itself
        $this->migrate(self::PUBLISH, required: false);

        $this->assertSame(['colors' => true, 'color_time' => true], $this->told(self::OLD), 'a phone that fetched the old colours must be told to fetch the six');
        $file = $this->file();
        $this->assertGreaterThan(self::OLD, $file['colors_updated_at']);
        $this->assertSame($file['colors_updated_at'], $file['color_setting_updated_at']);
        $this->assertSame((string) $file['colors_updated_at'], $this->row('colors_updated_at'), 'the table agrees with the file');
        $this->assertSame((string) $file['colors_updated_at'], $this->row('color_setting_updated_at'));
        $this->assertSame(77, $file['android_current_version'], 'what else the file holds is untouched');

        $this->assertSame((string) $file['colors_updated_at'], $this->getJson('/api/colors')->assertOk()->json('data.palette.version'), 'the colours answer carries the same number');
        $this->assertSame(['colors' => false, 'color_time' => false], $this->told($file['colors_updated_at']), 'a phone that fetched after the migration is not told again');
    }

    public function test_the_new_number_is_past_the_file_the_table_and_the_clock_and_never_goes_back(): void
    {
        $this->holdRow('colors_updated_at', time() + 9000);
        $this->holdRow('color_setting_updated_at', time() + 4000);
        file_put_contents(AppSetting::dataPath(), json_encode(['colors_updated_at' => time() + 6000, 'color_setting_updated_at' => time() + 5000]));
        $highest = (int) $this->row('colors_updated_at');

        $this->migrate(self::PUBLISH);
        $this->assertSame($highest + 1, $this->file()['colors_updated_at']);
        $this->assertSame($highest + 1, $this->file()['color_setting_updated_at']);

        $this->migrate(self::PUBLISH);
        $this->assertSame($highest + 2, $this->file()['colors_updated_at'], 'a second run moves it on, it never repeats a number a phone may hold');
    }

    public function test_the_other_keys_survive_and_the_old_public_file_is_read_while_the_file_is_not_there_yet(): void
    {
        unlink(AppSetting::dataPath());
        $old = (string) json_encode(['android_min_version' => 5, 'colors_updated_at' => 10]);
        file_put_contents(public_path('settings.json'), $old);

        $this->migrate(self::PUBLISH);

        $file = $this->file();
        $this->assertSame(5, $file['android_min_version'], 'the old file seeds the new one, as it does for the application');
        $this->assertGreaterThan(10, $file['colors_updated_at']);
        $this->assertSame($old, (string) file_get_contents(public_path('settings.json')), 'the old file is read, never written');
        $this->assertSame((string) $file['colors_updated_at'], $this->row('colors_updated_at'), 'a table with no such row is given one, the same number');
        $this->assertSame((string) $file['colors_updated_at'], $this->row('color_setting_updated_at'));
    }

    public function test_the_file_is_written_under_the_lock_file_the_application_uses(): void
    {
        $lock = AppSetting::dataPath() . '.lock';
        @unlink($lock);

        $this->migrate(self::PUBLISH);

        $this->assertFileExists($lock, 'a writer that takes another lock does not keep out a request that saves a key at the same moment');
    }

    public function test_the_cached_copy_of_the_settings_table_is_dropped_with_the_rows_it_held(): void
    {
        $this->holdRow('colors_updated_at', self::OLD);
        Cache::forget('all_settings');
        $this->assertSame((string) self::OLD, (string) CacheHelper::cacheSettings()->firstWhere('key', 'colors_updated_at')->value, 'the cache holds the table as it was');

        $this->migrate(self::PUBLISH);

        $this->assertSame((string) $this->file()['colors_updated_at'], (string) CacheHelper::cacheSettings()->firstWhere('key', 'colors_updated_at')->value, 'a reader of the cached table sees the new number');
    }

    public function test_a_file_that_cannot_be_written_stops_the_migration_instead_of_publishing_nothing(): void
    {
        $this->holdRow('colors_updated_at', 5);
        $blocker = (string) tempnam(sys_get_temp_dir(), 'blk');
        config(['app.settings_path' => $blocker . DIRECTORY_SEPARATOR . 'settings.json']);

        try {
            $this->migrate(self::PUBLISH);
            $this->fail('the migration went on although the file could not be written');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot reach the apps', $e->getMessage());
        } finally {
            @unlink($blocker);
        }
        $this->assertSame('5', $this->row('colors_updated_at'), 'the table is not moved ahead of the file');
    }
}
