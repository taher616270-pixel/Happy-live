<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * app-check answers the old "body theme" (a picture or a gradient behind every page, set on a settings tab that no longer exists) from the
 * rows that tab wrote. With no row the three gradient stops used to be a white written into the controller; the app paints a body theme only
 * from a picture or from a gradient of two stops or more, and answers a missing stop with its own palette's gradient, so a missing stop is an
 * empty one, as the app itself reads it. (The single `color` is not sent at all any more: AppCheckBodyThemeTest.)
 */
final class AppCheckBodyThemeHasNoFixedColourTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    private const ROWS = [
        'background_body_theme', 'background_body_theme_color', 'background_body_theme_color_one', 'background_body_theme_color_two',
        'background_body_theme_color_three', 'background_body_theme_image',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles('{}');
        DB::table('settings')->whereIn('key', self::ROWS)->delete();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function bodyTheme(): array
    {
        Cache::flush();

        return $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk()->json('background_body_theme');
    }

    public function test_with_no_row_the_stops_are_empty_not_a_white_of_the_server(): void
    {
        $this->assertSame(
            ['type' => 'color', 'gradient_one' => '', 'gradient_two' => '', 'gradient_three' => '', 'image' => ''],
            $this->bodyTheme(),
        );
    }

    public function test_a_body_theme_an_old_install_still_holds_is_answered_as_it_was(): void
    {
        $rows = [
            'background_body_theme' => 'gradient', 'background_body_theme_color' => '#AA0000', 'background_body_theme_color_one' => '#112233',
            'background_body_theme_color_two' => '#445566', 'background_body_theme_color_three' => '#778899', 'background_body_theme_image' => 'images/body.png',
        ];
        foreach ($rows as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->assertSame(
            ['type' => 'gradient', 'gradient_one' => '#112233', 'gradient_two' => '#445566', 'gradient_three' => '#778899', 'image' => 'images/body.png'],
            $this->bodyTheme(),
        );
    }

    public function test_the_controller_holds_no_colour_value(): void
    {
        $this->assertDoesNotMatchRegularExpression('/#[0-9A-Fa-f]{3,8}\b/', (string) file_get_contents(app_path('Http/Controllers/VersionController.php')));
    }
}
