<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Classes\AppSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * 2026_11_11_000600_retire_the_colour_time_version: color_setting_updated_at, the colour time that app-check no longer compares a phone with and that
 * nothing writes, goes out of the settings file. Nothing else in the file moves: not a key, not a type, not the colours version, so no phone is
 * told to fetch anything. A file that holds no colour time is not written at all.
 */
final class RetireTheColourTimeVersionTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    private const NUMBER = 1793280987;

    private const MIGRATION = '*_retire_the_colour_time_version.php';

    /** @return array<string, mixed> a server's settings file: the two colours numbers beside keys of every shape the file holds */
    private function server(): array
    {
        return [
            'colors_updated_at' => self::NUMBER,
            'color_setting_updated_at' => self::NUMBER + 50,
            'android_current_version' => 77,
            'android_version_names' => '{"77":"1.0.77"}',
            'a_switch' => true,
            'a_list' => [1, 2, ['x' => null, 'y' => 'z']],
            'a_name' => "Caf\u{e9} \u{633}\u{644}\u{627}\u{645}",
            'zero' => 0,
            'color_setting_updated_at_note' => 'a key that only starts like it',
            'x_color_setting_updated_at' => 'a key that only ends like it',
            'colors_updated_at_note' => 'and one like the other version',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles((string) json_encode($this->server()));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function migrate(string $pattern = self::MIGRATION): void
    {
        $files = glob(database_path('migrations/' . $pattern)) ?: [];
        $this->assertCount(1, $files, $pattern);
        (require $files[0])->up();
        $this->app->forgetInstance(AppSetting::class);
    }

    private function path(): string
    {
        return AppSetting::dataPath();
    }

    /** @return array<string, mixed> the settings file as it is on disk */
    private function file(): array
    {
        return json_decode((string) file_get_contents($this->path()), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> what the folder of the settings file holds */
    private function folder(): array
    {
        return array_values(array_diff(scandir(dirname($this->path())) ?: [], ['.', '..']));
    }

    public function test_the_colour_time_goes_and_every_other_key_stays_exactly_as_it_was(): void
    {
        $expected = $this->server();
        unset($expected['color_setting_updated_at']);
        $before = $this->folder();

        $this->migrate();

        $this->assertSame($expected, $this->file(), 'same keys, same order, same types');
        $this->assertSame(json_encode($expected), (string) file_get_contents($this->path()), 'written the way the application writes the file');
        $this->assertSame([], array_values(array_diff($this->folder(), $before, [basename($this->path()) . '.lock'])), 'no temp file is left in the folder');
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->migrate();
        $once = (string) file_get_contents($this->path());
        touch($this->path(), time() - 5000);
        clearstatcache();
        $mtime = filemtime($this->path());

        $this->migrate();

        $this->assertSame($once, (string) file_get_contents($this->path()));
        clearstatcache();
        $this->assertSame($mtime, filemtime($this->path()), 'the file was not written again');
    }

    public function test_a_file_without_the_colour_time_is_not_locked_or_written(): void
    {
        $plain = (string) json_encode(['colors_updated_at' => self::NUMBER, 'android_current_version' => 77]);
        file_put_contents($this->path(), $plain);
        touch($this->path(), time() - 5000);
        clearstatcache();
        $mtime = filemtime($this->path());
        @unlink($this->path() . '.lock');

        $this->migrate();

        $this->assertSame($plain, (string) file_get_contents($this->path()), 'not one byte moved');
        clearstatcache();
        $this->assertSame($mtime, filemtime($this->path()), 'the file was not written');
        $this->assertFileDoesNotExist($this->path() . '.lock', 'and nothing was locked: a new install runs this and has no file to take anything out of');
    }

    public function test_a_file_that_is_not_a_json_object_is_left_as_it_is(): void
    {
        foreach (['not json at all {', '', '12', '"color_setting_updated_at"', 'null'] as $content) {
            file_put_contents($this->path(), $content);

            $this->migrate();

            $this->assertSame($content, (string) file_get_contents($this->path()), var_export($content, true));
        }
    }

    public function test_no_file_at_all_is_no_error_and_creates_nothing(): void
    {
        unlink($this->path());
        @unlink($this->path() . '.lock');

        $this->migrate();

        $this->assertFileDoesNotExist($this->path());
        $this->assertFileDoesNotExist($this->path() . '.lock');
    }

    public function test_the_old_public_file_is_never_written(): void
    {
        unlink($this->path());
        $old = (string) json_encode(['color_setting_updated_at' => self::NUMBER, 'android_min_version' => 5]);
        file_put_contents(public_path('settings.json'), $old);

        $this->migrate();

        $this->assertSame($old, (string) file_get_contents(public_path('settings.json')), 'it is read by the application while the file is not there, never written by a migration');
        $this->assertFileDoesNotExist($this->path());
    }

    public function test_the_file_is_written_under_the_lock_file_the_application_uses(): void
    {
        $lock = $this->path() . '.lock';
        @unlink($lock);

        $this->migrate();

        $this->assertFileExists($lock, 'a writer that takes another lock does not keep out a request that saves a key at the same moment');
    }

    public function test_a_lock_that_cannot_be_taken_stops_the_migration_and_leaves_the_file(): void
    {
        $lock = $this->path() . '.lock';
        @unlink($lock);
        mkdir($lock);
        $before = (string) file_get_contents($this->path());

        try {
            $this->migrate();
            $this->fail('the migration went on although it could not take the lock');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot be locked', $e->getMessage());
        } finally {
            rmdir($lock);
        }
        $this->assertSame($before, (string) file_get_contents($this->path()));
    }

    public function test_the_colours_version_and_the_phones_are_not_touched(): void
    {
        $this->assertTrue($this->told(self::NUMBER - 1), 'a phone that holds an older number is told to fetch the colours');
        $this->assertFalse($this->told(self::NUMBER));

        $this->migrate();

        $this->assertSame(self::NUMBER, $this->file()['colors_updated_at']);
        $this->assertTrue($this->told(self::NUMBER - 1), 'still told');
        $this->assertFalse($this->told(self::NUMBER), 'and a phone that holds the version is not told to fetch because a number went');
    }

    public function test_after_the_colour_migrations_in_order_the_file_holds_the_colours_version_and_no_colour_time(): void
    {
        $this->migrate('2026_11_11_000000_reduce_panel_colors_to_six.php');
        $this->migrate('*_publish_the_colours_version.php');
        $this->assertArrayHasKey('color_setting_updated_at', $this->file(), 'the migration that publishes the version still writes both numbers');
        $this->migrate('*_remove_the_last_unread_colour_rows.php');

        $this->migrate();

        $file = $this->file();
        $this->assertArrayNotHasKey('color_setting_updated_at', $file);
        $this->assertGreaterThan(self::NUMBER, $file['colors_updated_at']);
        $this->assertTrue($this->told(self::NUMBER), 'a phone that fetched the old colours is told to fetch the six');
        $this->assertFalse($this->told($file['colors_updated_at']), 'and a phone that fetched them after is not');
    }

    /** whether app-check tells a phone that holds this number (color_time, as the first builds sent it) to fetch the colours */
    private function told(int $phoneHolds): bool
    {
        return (bool) $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50', 'color_time' => $phoneHolds])
            ->assertOk()->json('cache_update.color_time');
    }
}
