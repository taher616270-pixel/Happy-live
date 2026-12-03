<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Classes\AppSetting;
use App\Helpers\Common;
use App\Models\Setting;
use App\Support\PanelColors;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * A phone compares the colours version with the time it fetched the colours, so a version that does not move on a save is a save no phone is
 * told about. SettingObserver wrote the clock (the second) to it: two saves in the same second left it where it was, and a phone that had
 * fetched between them kept the first colours for good. The version is now the clock or one past the number already there, whichever is later,
 * for every writer (the observer, a save in the panel, "back to default"), and it is worked out under the lock the settings file is written
 * under, from the file, not from what the request read when it started.
 */
class ColoursVersionAlwaysMovesForwardTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    /** the frozen clock: a second the previous save was in as well */
    private const NOW = 1793280987;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::createFromTimestamp(self::NOW));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** @param array<string, int|string> $file */
    private function startWith(array $file): void
    {
        $this->backupAppSettingsFiles((string) json_encode($file));
        Cache::flush();
    }

    /** @return array<string, mixed> the settings file as it is on disk */
    private function file(): array
    {
        return json_decode((string) file_get_contents(AppSetting::dataPath()), true, 512, JSON_THROW_ON_ERROR);
    }

    private function version(): int
    {
        return (int) $this->file()['colors_updated_at'];
    }

    /** through the model, as every writer does: the observer is what moves the version */
    private function saveColour(string $role, string $hex): void
    {
        Setting::updateOrCreate(['key' => PanelColors::key($role)], ['value' => $hex]);
    }

    public function test_three_saves_in_the_same_second_leave_three_versions(): void
    {
        $this->startWith(['colors_updated_at' => self::NOW]);

        $seen = [];
        foreach (['#111111', '#222222', '#333333'] as $hex) {
            $this->saveColour('primary', $hex);
            $seen[] = $this->version();
        }

        $this->assertSame([self::NOW + 1, self::NOW + 2, self::NOW + 3], $seen);
    }

    public function test_a_version_that_is_ahead_of_the_clock_is_not_taken_back(): void
    {
        $this->startWith(['colors_updated_at' => self::NOW + 500]);

        $this->saveColour('background', '#ABCDEF');

        $this->assertSame(self::NOW + 501, $this->version());
    }

    public function test_the_version_is_the_clock_when_the_clock_is_past_it_not_one_past_an_old_number(): void
    {
        $this->startWith(['colors_updated_at' => self::NOW - 3600]);

        $this->saveColour('card', '#FEFEFE');

        $this->assertSame(self::NOW, $this->version());
    }

    public function test_the_colour_time_of_before_is_neither_passed_nor_written(): void
    {
        // a server from before the colour time was retired still holds it, and the page of the app's settings used to leave it the later of the two
        $this->startWith(['colors_updated_at' => self::NOW, 'color_setting_updated_at' => self::NOW + 900]);

        $this->saveColour('header', '#445566');

        $this->assertSame(self::NOW + 1, $this->version(), 'the version goes past its own number only: no phone was ever shown the other');
        $this->assertSame(self::NOW + 900, $this->file()['color_setting_updated_at'], 'and the old number is left as it was');
    }

    public function test_a_save_after_another_worker_wrote_a_later_version_goes_past_that_one(): void
    {
        $this->startWith(['colors_updated_at' => self::NOW]);
        $this->assertSame(self::NOW, settings()->get('colors_updated_at'), 'this request has read the file');
        // another worker saves in the meantime: the file moves, what this request read does not
        file_put_contents(AppSetting::dataPath(), json_encode(['colors_updated_at' => self::NOW + 50]));

        $this->saveColour('primary', '#0A0B0C');

        $this->assertSame(self::NOW + 51, $this->version());
    }

    public function test_a_save_in_the_panel_and_back_to_default_pass_the_old_version_every_time(): void
    {
        $this->startWith(['colors_updated_at' => self::NOW]);
        $steps = [
            'a save of one colour' => fn () => PanelColors::save(['primary' => '#B0267F']),
            'a save of two' => fn () => PanelColors::save(['primary' => '#2E7D32', 'secondary' => '#7B1FA2']),
            'back to default' => fn () => PanelColors::reset(),
            'back to default again, nothing to change' => fn () => PanelColors::reset(),
        ];

        $last = self::NOW;
        foreach ($steps as $name => $step) {
            $step();
            $this->assertGreaterThan($last, $this->version(), $name);
            $this->assertArrayNotHasKey('color_setting_updated_at', $this->file(), "$name: the retired colour time is not written");
            $last = $this->version();
        }
    }

    public function test_advance_gives_every_key_one_number_the_one_past_the_highest_and_returns_it(): void
    {
        $this->startWith(['a_version' => 10, 'b_version' => 40, 'android_current_version' => 77]);

        $this->assertSame(41, settings()->advance(['a_version', 'b_version', 'c_version'], 25));

        $file = $this->file();
        $this->assertSame([41, 41, 41], [$file['a_version'], $file['b_version'], $file['c_version']]);
        $this->assertSame(77, $file['android_current_version'], 'what else the file holds is untouched');
        $this->assertSame(41, settings()->get('b_version'), 'and the request sees what it wrote');
    }

    public function test_advance_takes_the_clock_when_it_is_past_every_key(): void
    {
        $this->startWith(['a_version' => 10]);

        $this->assertSame(1000, settings()->advance(['a_version', 'b_version'], 1000));
        $this->assertSame(1000, $this->file()['b_version']);
    }

    public function test_advance_writes_under_the_lock_file_every_write_takes(): void
    {
        $this->startWith([]);
        $lock = AppSetting::dataPath() . '.lock';
        @unlink($lock);

        settings()->advance(['a_version'], 5);

        $this->assertFileExists($lock, 'a writer that takes another lock does not keep out a request that saves a key at the same moment');
    }

    public function test_advance_refuses_a_key_the_settings_guard_protects_and_writes_none_of_them(): void
    {
        $this->startWith(['a_version' => 10]);

        try {
            settings()->advance(['a_version', 'smtp_host'], 500);
            $this->fail('a protected key was moved');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Protected key write blocked', $e->getMessage());
        }
        $this->assertSame(['a_version' => 10], $this->file());
    }

    public function test_set_still_refuses_a_protected_key_and_the_sanctioned_gate_still_opens_it(): void
    {
        $this->startWith([]);

        try {
            settings()->set('smtp_host', 'mail.example.test');
            $this->fail('a protected key was written');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Protected key write blocked', $e->getMessage());
        }
        $this->assertSame([], $this->file());

        Common::withGuardedKeyWrite(fn () => settings()->set('smtp_host', 'mail.example.test'));
        $this->assertSame('mail.example.test', $this->file()['smtp_host']);
    }
}
