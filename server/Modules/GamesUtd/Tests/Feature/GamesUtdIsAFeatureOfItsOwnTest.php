<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\AppFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * UTD Games is a feature of its own: it has no parent, its market page names no other games feature, `games` is no
 * requirement and the wallet is. The upgrade never touches the data of an older server.
 */
final class GamesUtdIsAFeatureOfItsOwnTest extends TestCase
{
    use DatabaseTransactions;

    /** The words that name the games feature or its catalogue, per language: none may be in the page's `deps`. */
    private const GAMES_FEATURE_WORDS = [
        'en' => ['Games', 'catalogue'],
        'ar' => ['الألعاب', 'الكتالوج'],
        'fr' => ['Jeux', 'catalogue'],
        'hi' => ['गेम्स', 'कैटलॉग'],
        'bn' => ['গেমস', 'ক্যাটালগ'],
        'ur' => ['گیمز', 'کیٹلاگ'],
        'tr' => ['Oyunlar', 'katalog'],
        'fa' => ['بازی', 'کاتالوگ'],
        'de' => ['Spiele', 'Katalog'],
        'ru' => ['Игры', 'Игр', 'каталог', 'Games'],
        'zh' => ['游戏', '目录'],
        'ko' => ['게임', '카탈로그'],
    ];

    private const LANGS = ['en', 'ar', 'fr', 'hi', 'bn', 'ur', 'tr', 'fa', 'de', 'ru', 'zh', 'ko'];

    /** @return array<string,mixed> */
    private function readJson(string $file): array
    {
        $data = json_decode((string) file_get_contents(base_path('Modules/GamesUtd/' . $file)), true);
        $this->assertIsArray($data, $file);

        return $data;
    }

    public function test_the_manifest_is_a_feature_without_a_parent_that_holds_the_games_and_needs_the_wallet(): void
    {
        $m = $this->readJson('feature.json');

        $this->assertSame('feature', $m['kind']);
        $this->assertArrayNotHasKey('parent', $m);
        $this->assertArrayNotHasKey('bundles', $m, 'the games are in this module since 2.3.0: nothing is bundled');
        $this->assertSame([], array_values(array_filter($m['requires'], fn (string $r) => explode('@', $r)[0] === 'games')), 'games is no requirement: it is this feature');
        $this->assertContains('wallet@^1', $m['requires'], 'UTD Games needs the wallet');
        $this->assertContains('profile@^2', $m['requires'], 'the games ask for Profile (free on the market): the package is refused without it');
        $this->assertSame(['games'], $m['legacy_switches'], 'the games tab switch of a server from before the fold stays the games tab switch');
        $this->assertGreaterThanOrEqual(0, version_compare($m['version'], '2.3.0'));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesWorld')]
    public function test_the_world_stays_an_addon_of_games_utd_and_never_of_games(): void
    {
        $w = $this->readJson('../GamesWorld/feature.json');

        $this->assertSame('games_utd', $w['parent']);
        $this->assertNotContains('games@^1', $w['requires']);
        $this->assertNotContains('games', $w['requires']);
        $this->assertSame('1.0.4', $w['version'], 'the world is not touched');
    }

    public function test_the_market_page_has_no_parent_requires_only_profile_and_no_games_feature_text_in_any_language(): void
    {
        $l = $this->readJson('market/listing.json');

        $this->assertSame('feature', $l['kind']);
        $this->assertSame([], $l['addon_of']);
        $this->assertSame(['profile'], $l['requires'], 'the buyer needs Profile, and only Profile');
        $this->assertEqualsCanonicalizing(self::LANGS, array_keys($l['t']));
        $this->assertEqualsCanonicalizing(self::LANGS, array_keys(self::GAMES_FEATURE_WORDS));
        foreach (self::LANGS as $lang) {
            $t = $l['t'][$lang];
            foreach (self::GAMES_FEATURE_WORDS[$lang] as $word) {
                $this->assertStringNotContainsStringIgnoringCase($word, $t['deps'], "$lang: the page must not name the games feature or its catalogue ($word)");
            }
            $this->assertStringNotContainsString('Quantum Nexus', $t['deps'], $lang);
            $this->assertStringContainsString('Profile', $t['deps'], "$lang: the page names the Profile feature the buyer needs");
            $this->assertStringContainsString('2026-12-02', $t['deps'], "$lang: the page says which App Go base the buyer needs");
            $this->assertStringNotContainsString('Quantum', implode(' ', $t['what']), "$lang: the provider's name is never shown");
            $this->assertCount(4, $t['what'], $lang);
            $text = json_encode($t, JSON_UNESCAPED_UNICODE);
            // The engine's name is built from two parts, because no shipped file may spell it.
            $this->assertStringNotContainsStringIgnoringCase('live' . 'kit', $text, $lang);
            $this->assertStringNotContainsString("\u{0628}\u{0628}\u{0644}\u{0627}\u{0634}", $text, $lang);
            $this->assertStringNotContainsStringIgnoringCase('keeps the catalogue', $text, $lang);
        }
        $this->assertStringContainsString('free on the market', $l['t']['en']['deps']);
        $this->assertStringContainsString('Requires App Go base from 2026-12-02 or newer.', $l['t']['en']['deps']);
        $this->assertStringContainsString('home screen', $l['t']['en']['what'][3]);
        $this->assertStringNotContainsStringIgnoringCase('live', $l['t']['en']['what'][3], 'the live stream entry is not built yet: not promised');
    }

    public function test_the_upgrade_keeps_every_older_migration_and_adds_only_the_studio_tables(): void
    {
        $files = array_map('basename', glob(base_path('Modules/GamesUtd/Database/Migrations/*.php')) ?: []);
        sort($files);

        $this->assertContains('2026_11_26_100000_create_the_world_launch_token_and_purchase_tables.php', $files, 'the world tables of 2.1.26 are still there, unchanged');
        $newer = array_values(array_filter($files, fn ($f) => $f > '2026_11_26_100000_create_the_world_launch_token_and_purchase_tables.php'));
        $this->assertSame([
            '2026_12_03_100000_create_the_studios_and_wave_sessions_tables.php',
            '2026_12_03_110000_create_the_wave_flows_table.php',
            '2026_12_03_130000_add_the_held_resolution_and_the_app_session_to_the_studio_tables.php',
            '2026_12_12_100000_move_the_games_icon_to_the_games_utd_key.php',
            '2026_12_12_110000_the_games_panel_rows_belong_to_games_utd.php',
            '2026_12_14_100000_add_the_caller_address_to_the_game_win_marks.php',
        ], $newer, '2.2.1 adds the studio tables and two columns on them, 2.3.0 the icon key and the panel records of the folded games, 2.3.3 the caller address of a win mark (a migration already recorded is never edited), and nothing else');
    }

    public function test_an_old_buyers_switch_row_is_left_as_it_is(): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'games'], ['status' => 1, 'name' => 'games']);
        AppFeature::query()->updateOrCreate(['slug' => 'games_utd'], ['status' => 0, 'name' => 'UTD Games Feature']);
        Cache::flush();

        $migration = require base_path('Modules/GamesUtd/Database/Migrations/2026_10_20_100000_open_the_games_utd_switch_row.php');
        $migration->up();

        $this->assertSame(0, (int) AppFeature::query()->where('slug', 'games_utd')->value('status'), 'an existing row, closed by the owner, is never opened');
        $this->assertSame(1, AppFeature::query()->where('slug', 'games_utd')->count());
    }
}
