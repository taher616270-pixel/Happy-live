<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Admin\Support\GameCells;
use Tests\TestCase;

/** The report cells are the panel kit's: a tone class, no style attribute, no colour, and the player's text escaped. */
final class GameCellsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // The profile feature answers the picture only while it is on.
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['name' => 'Profile', 'name_ar' => 'Profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        \App\Support\FeatureSwitch::flush();
    }

    private function playerWithAvatar(string $name, ?string $avatar): User
    {
        $id = DB::table('users')->insertGetId(['name' => $name, 'uid' => 'GC' . random_int(100000, 999999), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('profiles')->insert(['user_id' => $id, 'avatar' => $avatar, 'created_at' => now(), 'updated_at' => now()]);

        return User::query()->with('profile')->findOrFail($id);
    }

    public function test_a_player_cell_is_drawn_from_the_real_user_with_the_profile_picture(): void
    {
        $html = GameCells::user($this->playerWithAvatar('Sami', 'p/sami.png'), null);

        $this->assertStringContainsString('sami.png', $html);
        $this->assertStringContainsString('Sami', $html);
    }

    public function test_the_player_reports_grid_renders_a_row_of_a_player_with_a_profile(): void
    {
        $player = $this->playerWithAvatar('Reporty', 'p/reporty.png');
        DB::table('coin_game_users_archive')->insert([
            'id' => (int) DB::table('coin_game_users_archive')->max('id') + 1, 'user_id' => $player->id, 'game_id' => 1, 'coins' => 50, 'type' => 1, 'created_ym' => now()->format('Ym'), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = app(\Modules\GamesUtd\Services\CoinGameUserService::class)->buildGrid_details($player->id)->render();

        $this->assertMatchesRegularExpression('/<img class="pnl-ucell__av" src="[^"]*reporty.png"/', $html);
    }
    public function test_a_deleted_player_shows_its_id_and_does_not_break_the_cell(): void
    {
        $html = GameCells::user(null, 'GONE77');

        $this->assertStringContainsString('GONE77', $html);
    }

    public function test_an_amount_is_a_badge_whose_tone_follows_the_sign(): void
    {
        $this->assertStringContainsString('pnl-badge--success', GameCells::amount(1200));
        $this->assertStringContainsString('1,200', GameCells::amount(1200));
        $this->assertStringContainsString('pnl-badge--danger', GameCells::amount(-5));
        $this->assertStringContainsString('pnl-badge--neutral', GameCells::amount(0));
        $this->assertStringContainsString('pnl-badge--danger', GameCells::amount(40, 'danger'));
    }

    public function test_no_cell_carries_a_style_or_a_colour_and_a_name_is_escaped(): void
    {
        $html = GameCells::game('<script>alert(1)</script>', 5, '/admin/all-games/5', null)
            . GameCells::user($this->playerWithAvatar('"><img src=x onerror=1>', 'p/a.png'), '123')
            . GameCells::notice('warning', 'Note', 'text')
            . GameCells::label('Win', 'success');

        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|color:/', $html);
    }

    public function test_the_games_code_has_no_inline_style_or_colour(): void
    {
        foreach ([base_path('Modules/GamesUtd')] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', (string) $file);
                if (! preg_match('/\.(php|blade\.php)$/', $path) || str_contains($path, '/Tests/') || str_contains($path, '/Database/')) {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression("/style\s*=\s*['\"]|color\s*:\s*[#a-z]|#[0-9a-fA-F]{6}\b/", (string) file_get_contents($path), $path);
            }
        }
    }
}
