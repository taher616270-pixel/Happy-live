<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Support\AppIcons;
use Tests\TestCase;

/**
 * The games icon is one the admin may swap (Settings > App icons): the feature declares it with its label and its
 * default picture.
 */
final class GamesDeclaresItsMenuIconTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AppIcons::flush();
    }

    protected function tearDown(): void
    {
        AppIcons::flush();
        parent::tearDown();
    }

    public function test_the_menu_icon_is_declared_by_the_games_feature_with_a_label_and_a_default(): void
    {
        $entry = AppIcons::entry('games_utd.menu.icon');

        $this->assertNotNull($entry, 'games_utd.menu.icon is not declared');
        $this->assertSame('games_utd', $entry['feature']);
        $this->assertSame('menu', $entry['surface']);
        $this->assertSame('none', $entry['tint']);
        $this->assertNotSame('games_utd::app_icons.icon', $entry['label'], 'a real name, not the key');
        $this->assertSame('app-icons/games_utd/menu_icon.webp', $entry['default']);
    }

    public function test_the_default_file_ships_with_the_feature_and_is_the_square_webp_the_app_bundles(): void
    {
        $file = module_path('GamesUtd', 'Resources/public/app-icons/games_utd/menu_icon.webp');

        $this->assertFileExists($file);
        [$w, $h] = getimagesize($file);
        $this->assertSame(192, $w);
        $this->assertSame(192, $h);
    }

    public function test_the_label_is_in_english_and_in_arabic(): void
    {
        $en = require module_path('GamesUtd', 'Resources/lang/en/app_icons.php');
        $ar = require module_path('GamesUtd', 'Resources/lang/ar/app_icons.php');

        $this->assertSame('Games icon (shown everywhere in the app)', $en['icon']);
        $this->assertNotSame($en['icon'], $ar['icon']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar['icon']);
    }

    public function test_it_is_the_only_games_icon_key_and_the_old_home_button_key_is_gone(): void
    {
        $keys = array_map(
            static fn (array $e): string => $e['key'],
            json_decode((string) file_get_contents(module_path('GamesUtd', 'feature.json')), true)['slots']['app_icons'],
        );

        $this->assertSame(['games_utd.menu.icon'], $keys);
        $this->assertNull(AppIcons::entry('games.home.button'));
        $this->assertFileDoesNotExist(module_path('GamesUtd', 'Resources/public/app-icons/games_utd/home_button.png'));
    }

    public function test_the_default_is_the_3d_picture_with_alpha_and_light_enough_for_the_limit(): void
    {
        $file = module_path('GamesUtd', 'Resources/public/app-icons/games_utd/menu_icon.webp');

        $this->assertLessThanOrEqual(64 * 1024, filesize($file));
        $im = imagecreatefromwebp($file);
        $this->assertSame(127, (imagecolorat($im, 0, 0) >> 24) & 0x7F, 'the corner is transparent: the picture is a round ring, not a square');
    }

    public function test_the_old_3d_games_picture_is_in_no_default_icon_and_no_spec_line(): void
    {
        $old = 'f603d175a3c9a6d412e5fbe9d3ac488b4a8a2c57ae5b287587e3897557620dba';

        $found = [];
        foreach (glob(base_path('Modules/*/Resources/public/app-icons/*/*')) ?: [] as $file) {
            if (is_file($file) && hash_file('sha256', $file) === $old) {
                $found[] = $file;
            }
        }
        $this->assertSame([], $found, 'the old games icon came back');
        $this->assertStringNotContainsString($old, (string) file_get_contents(base_path('docs/app-icons.json')));
    }

    /** The rooms' own games picture is read where that feature is installed. */
    #[\PHPUnit\Framework\Attributes\Group('needs:VoiceRooms')]
    public function test_the_rooms_games_picture_is_not_the_old_3d_one(): void
    {
        $this->assertNotSame('f603d175a3c9a6d412e5fbe9d3ac488b4a8a2c57ae5b287587e3897557620dba', hash_file('sha256', module_path('VoiceRooms', 'Resources/public/app-icons/voice_rooms/games.webp')));
    }
}
