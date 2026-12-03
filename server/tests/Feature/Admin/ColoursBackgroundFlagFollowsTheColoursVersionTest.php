<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Classes\AppSetting;
use App\Support\PanelColors;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * app-check's cache_update.background is the colours version against the time the phone stored the colours answer (its ground_time: the background
 * rides that answer). It read ground_updated_at, a number nothing has written since the background stopped being a setting of its own, so it
 * answered false to every phone whatever the panel saved, while the app (every build, the shipped one included) sends ground_time and fetches the
 * colours again when the flag is true.
 */
class ColoursBackgroundFlagFollowsTheColoursVersionTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    /** the colours version of the file: the one number every flag of the colours is compared with */
    private const COLOURS = 1793280987;
    /** the colour time of before (a server that has not retired it yet still holds it): ahead of the version, and nothing reads it */
    private const COLOUR_TIME = 1793280987 + 777;
    /** the key the background flag used to read, far past every phone's stamp */
    private const DEAD_KEY = 1793280987 + 1000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles((string) json_encode([
            'colors_updated_at' => self::COLOURS,
            'color_setting_updated_at' => self::COLOUR_TIME,
            'ground_updated_at' => self::DEAD_KEY,
        ]));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /**
     * What app-check answers a phone that holds these stamps.
     *
     * @param  array<string, int|string>  $stamps  ground_time, colors_updated_time, color_time: what the phone sends, and only what it sends
     * @return array<string, bool>
     */
    private function told(array $stamps): array
    {
        return $this->postJson('api/config/app-check', $stamps + ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])
            ->assertOk()->json('cache_update');
    }

    public function test_a_phone_whose_background_is_older_than_the_colours_version_is_told_to_fetch_it(): void
    {
        $this->assertTrue($this->told(['ground_time' => self::COLOURS - 1])['background']);
        $this->assertTrue($this->told(['ground_time' => self::COLOURS - 40])['background'], 'a little before the version');
        $this->assertTrue($this->told(['ground_time' => (self::COLOURS - 1) * 1000])['background'], 'a stamp in milliseconds is read as the other flags read it');
    }

    public function test_a_phone_that_holds_the_colours_version_or_a_later_time_is_not_told(): void
    {
        $this->assertFalse($this->told(['ground_time' => self::COLOURS])['background']);
        $this->assertFalse($this->told(['ground_time' => self::COLOURS + 5])['background']);
    }

    public function test_a_phone_that_sends_no_background_time_is_not_told(): void
    {
        $this->assertFalse($this->told([])['background'], 'an absent time is "I do not know mine", never "fetch"');
        $this->assertFalse($this->told(['ground_time' => 0])['background']);
    }

    public function test_the_number_nothing_writes_decides_nothing(): void
    {
        $this->assertFalse($this->told(['ground_time' => self::COLOURS])['background'], 'ground_updated_at is far ahead of the phone and the flag stays false');

        $file = json_decode((string) file_get_contents(AppSetting::dataPath()), true, 512, JSON_THROW_ON_ERROR);
        unset($file['ground_updated_at']);
        file_put_contents(AppSetting::dataPath(), json_encode($file));
        $this->app->forgetInstance(AppSetting::class);

        $this->assertTrue($this->told(['ground_time' => self::COLOURS - 1])['background'], 'with no such number at all the colours version still tells the phone');
    }

    public function test_each_flag_compares_the_colours_version_with_the_stamp_the_phone_keeps_for_it(): void
    {
        $fresh = ['ground_time' => self::COLOURS, 'colors_updated_time' => self::COLOURS, 'color_time' => self::COLOURS];

        $backgroundStale = $this->told(['ground_time' => self::COLOURS - 10] + $fresh);
        $this->assertSame(['background' => true, 'colors' => false, 'color_time' => false], $this->flags($backgroundStale));

        $coloursStale = $this->told(['colors_updated_time' => self::COLOURS - 10] + $fresh);
        $this->assertSame(['background' => false, 'colors' => true, 'color_time' => false], $this->flags($coloursStale));

        $colourTimeStale = $this->told(['color_time' => self::COLOURS - 10] + $fresh);
        $this->assertSame(['background' => false, 'colors' => false, 'color_time' => true], $this->flags($colourTimeStale), 'color_time is compared with the colours version too, not with a number of its own');
    }

    public function test_the_colour_time_of_before_ahead_of_the_version_tells_no_phone_that_holds_the_version(): void
    {
        $answer = $this->told(['ground_time' => self::COLOURS, 'colors_updated_time' => self::COLOURS, 'color_time' => self::COLOURS]);

        $this->assertSame(['background' => false, 'colors' => false, 'color_time' => false], $this->flags($answer));
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array{background: bool, colors: bool, color_time: bool}
     */
    private function flags(array $answer): array
    {
        return ['background' => $answer['background'], 'colors' => $answer['colors'], 'color_time' => $answer['color_time']];
    }

    public function test_a_save_in_the_panel_tells_the_phones_that_hold_the_background_of_before(): void
    {
        $this->assertFalse($this->told(['ground_time' => self::COLOURS])['background'], 'nothing saved yet');

        $this->assertSame([], PanelColors::save(['primary' => '#B0267F']));

        $this->assertTrue($this->told(['ground_time' => self::COLOURS])['background'], 'a phone that holds the background of before the save is told');
        $version = (int) settings()->get('colors_updated_at');
        $this->assertFalse($this->told(['ground_time' => $version])['background'], 'and once it has fetched, it is not told again');
    }
}
