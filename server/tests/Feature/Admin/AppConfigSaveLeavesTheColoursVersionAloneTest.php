<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Classes\AppSetting;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Settings > App appearance (SettingsController::updateAppConfig) wrote the colour time on every save of its page, a colour in it or not: a save
 * of the support number moved color_setting_updated_at, app-check answered color_time=true to every phone, and every phone fetched the colours
 * again. There is one version of the colours now (colors_updated_at). A save moves it when it saves what the colours answer is built from (the
 * six colours, a bottom-bar icon) and for no other key, and app-check's three flags (colors, color_time, background) are that version against the
 * stamp the phone keeps for each: the oldest builds, which send only color_time, are told exactly when the colours changed since they fetched.
 */
class AppConfigSaveLeavesTheColoursVersionAloneTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile, ProvisionsAdminRbac;

    /** the version the colours are at, and the stamp of a phone that fetched them then */
    private const VERSION = 1793280987;

    /** the colour time of a server from before the two versions became one: nothing writes or reads it any more */
    private const RETIRED = 'color_setting_updated_at';

    private const NOBODY_IS_TOLD = ['colors' => false, 'color_time' => false, 'background' => false];

    private const EVERYBODY_IS_TOLD = ['colors' => true, 'color_time' => true, 'background' => true];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        // a server as it is today: both numbers in the file, the same, since the migration that publishes the version
        $this->backupAppSettingsFiles((string) json_encode(['colors_updated_at' => self::VERSION, self::RETIRED => self::VERSION, 'android_current_version' => 77]));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-appconfig-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    /** a page of the panel saved the way the panel saves it */
    private function submit(string $path, array $data): void
    {
        $this->actingAs($this->admin(), 'admin')->post($path, $data)->assertRedirect();
    }

    /** @return array<string, mixed> the settings file as it is on disk */
    private function file(): array
    {
        return json_decode((string) file_get_contents(AppSetting::dataPath()), true, 512, JSON_THROW_ON_ERROR);
    }

    /** the file as another process left it: this request reads it afresh */
    private function writeFile(array $file): void
    {
        file_put_contents(AppSetting::dataPath(), json_encode($file));
        $this->app->forgetInstance(AppSetting::class);
    }

    /**
     * What app-check answers a phone that sends these stamps (and only these).
     *
     * @param  array<string, int|string>  $stamps
     * @return array{colors: bool, color_time: bool, background: bool}
     */
    private function told(array $stamps): array
    {
        $this->app['auth']->forgetGuards();
        $answer = $this->postJson('api/config/app-check', $stamps + ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk()->json('cache_update');

        return ['colors' => $answer['colors'], 'color_time' => $answer['color_time'], 'background' => $answer['background']];
    }

    /** what the shipped app sends: the one stamp it keeps for the colours answer, under the three names the flags are compared by */
    private function stampOfThePhone(int $time): array
    {
        return ['colors_updated_time' => $time, 'color_time' => $time, 'ground_time' => $time];
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function savesWithNoColourInThem(): array
    {
        return [
            'the support number' => [['support_whatsapp' => '+201000000000']],
            'a key of a feature' => [['qa_page_note' => 'a note']],
            'a colour a feature keeps for itself' => [['agency_badge_color' => '#123456']],
            'a colour left empty, which is never stored' => [['text_color' => '']],
            'nothing the page knows' => [[]],
        ];
    }

    /** @param array<string, string> $data */
    #[DataProvider('savesWithNoColourInThem')]
    public function test_a_save_of_the_page_with_no_colour_in_it_does_not_move_the_version_and_no_phone_is_told(array $data): void
    {
        $this->assertSame(self::NOBODY_IS_TOLD, $this->told($this->stampOfThePhone(self::VERSION)), 'the phone holds the version');

        $this->submit('/admin/app-config/update', $data);

        $this->assertSame(self::NOBODY_IS_TOLD, $this->told($this->stampOfThePhone(self::VERSION)), 'a phone that fetched the colours is made to fetch them again by a save that changed none');
        $this->assertSame(self::NOBODY_IS_TOLD, $this->told(['color_time' => self::VERSION]), 'the oldest builds send only this stamp');
        $file = $this->file();
        $this->assertSame(self::VERSION, $file['colors_updated_at'], 'the colours version');
        $this->assertSame(self::VERSION, $file[self::RETIRED], 'the colour time of before is not written either');
    }

    public function test_a_bottom_bar_icon_saved_on_the_page_moves_the_version_once_and_tells_the_phone_that_holds_the_old_one(): void
    {
        // the bar's icons are no field of this page any more: they are changed in Settings > App icons, and that write moves the colours version (AppIcons::publish)
        // a base alone has no bottom bar: a feature puts a tab there (its screen names the slot), so this one puts a stand-in tab in slot 3
        \App\Admin\Support\PanelSlots::register('default_screen.option', 'qa_bar_tab_3', 'qa', ['nav_tab' => 3, 'label' => 'QA tab', 'enabled' => fn (): bool => true]);
        \App\Support\AppIcons::flush();
        try {
            \App\Support\AppIcons::reset(\App\Support\AppIcons::NAV_PREFIX . '3.active');
        } finally {
            \App\Admin\Support\PanelSlots::forget('default_screen.option', 'qa_bar_tab_3');
            \App\Support\AppIcons::flush();
        }

        $file = $this->file();
        $this->assertGreaterThan(self::VERSION, $file['colors_updated_at'], 'the icon is what the colours answer is built from');
        $this->assertSame(self::VERSION, $file[self::RETIRED], 'the colour time of before is not written');
        $this->assertSame(self::EVERYBODY_IS_TOLD, $this->told($this->stampOfThePhone(self::VERSION)), 'a phone that holds the colours of before the save');
        $this->assertTrue($this->told(['color_time' => self::VERSION])['color_time'], 'the oldest builds send only this stamp');
        $this->assertSame(self::NOBODY_IS_TOLD, $this->told($this->stampOfThePhone($file['colors_updated_at'])), 'and once it has fetched, it is not told again');
    }

    public function test_a_colour_saved_on_the_colours_page_tells_the_phones_and_a_save_that_changes_nothing_does_not(): void
    {
        $this->submit('/admin/app-colors/update', ['colors' => ['primary' => '#B0267F']]);

        $file = $this->file();
        $this->assertGreaterThan(self::VERSION, $file['colors_updated_at']);
        $this->assertSame(self::VERSION, $file[self::RETIRED], 'the colour time of before is not written');
        $this->assertSame(self::EVERYBODY_IS_TOLD, $this->told($this->stampOfThePhone(self::VERSION)));

        $this->submit('/admin/app-colors/update', ['colors' => ['primary' => '#B0267F']]);

        $this->assertSame($file['colors_updated_at'], $this->file()['colors_updated_at'], 'the same colour saved again is no change');
        $this->assertSame(self::NOBODY_IS_TOLD, $this->told($this->stampOfThePhone($file['colors_updated_at'])));
    }

    public function test_the_retired_ways_of_choosing_a_look_are_refused_by_the_page_and_nothing_is_stored(): void
    {
        $look = 'app_ui_' . 'variant';
        $flag = 'is_new_' . 'theme_enabled';
        DB::table('settings')->whereIn('key', [$look, $flag])->delete();
        Cache::flush();

        $this->submit('/admin/app-config/update', [$look => 'asri', $flag => '1', 'support_whatsapp' => '+201000000001']);

        $this->assertSame(0, DB::table('settings')->whereIn('key', [$look, $flag])->count(), 'a post that carries the retired fields stores neither');
        $this->assertSame('+201000000001', DB::table('settings')->where('key', 'support_whatsapp')->value('value'), 'the rest of the page is still saved');
    }

    /** @return array<string, array{0: int|string, 1: bool}> what a phone that sends only color_time (the first builds did) holds, and whether it is told */
    public static function stampsOfTheOldestBuilds(): array
    {
        return [
            'a second before the version' => [self::VERSION - 1, true],
            'a day before the version' => [self::VERSION - 86400, true],
            'the version' => [self::VERSION, false],
            'after the version' => [self::VERSION + 5, false],
            'a second before it, in milliseconds' => [(self::VERSION - 1) * 1000, true],
            'the version, in milliseconds' => [self::VERSION * 1000, false],
            'as text' => [(string) (self::VERSION - 1), true],
            'zero: it does not know its time' => [0, false],
            'empty: it does not know its time' => ['', false],
        ];
    }

    #[DataProvider('stampsOfTheOldestBuilds')]
    public function test_a_phone_that_sends_only_color_time_is_told_exactly_when_the_colours_changed_since_it_fetched(int|string $stamp, bool $expected): void
    {
        $this->assertSame(['colors' => false, 'color_time' => $expected, 'background' => false], $this->told(['color_time' => $stamp]));
    }

    public function test_a_phone_that_sends_no_stamp_at_all_is_never_told(): void
    {
        $this->assertSame(self::NOBODY_IS_TOLD, $this->told([]));
    }

    public function test_the_colour_time_an_old_file_still_holds_decides_nothing(): void
    {
        $file = $this->file();
        $file[self::RETIRED] = self::VERSION + 1000000;
        $this->writeFile($file);
        $this->assertFalse($this->told(['color_time' => self::VERSION])['color_time'], 'far ahead of the phone, and the phone is not told');

        unset($file[self::RETIRED]);
        $this->writeFile($file);
        $this->assertTrue($this->told(['color_time' => self::VERSION - 1])['color_time'], 'with no colour time at all the colours version still tells the phone');
    }

    public function test_a_server_whose_file_has_no_colours_version_tells_nobody(): void
    {
        $this->writeFile([self::RETIRED => self::VERSION + 5000, 'android_current_version' => 77]);

        $this->assertSame(self::NOBODY_IS_TOLD, $this->told($this->stampOfThePhone(self::VERSION - 100)), 'nothing was published: the colour time of before is not a publication');
    }
}
