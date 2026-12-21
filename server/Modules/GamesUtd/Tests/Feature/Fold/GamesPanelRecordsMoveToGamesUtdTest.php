<?php

namespace Modules\GamesUtd\Tests\Feature\Fold;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The games' menu and permission records (feature_slug `games`) become UTD Games', so its switch hides the games
 * pages and its removal takes them. Only the records move; the menu rows and permissions stay as they are.
 */
final class GamesPanelRecordsMoveToGamesUtdTest extends TestCase
{
    use DatabaseTransactions;

    private function migrate(): void
    {
        (require base_path('Modules/GamesUtd/Database/Migrations/2026_12_12_110000_the_games_panel_rows_belong_to_games_utd.php'))->up();
    }

    private function record(string $slug, string $kind, string $key, int $id): void
    {
        DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => $slug, 'kind' => $kind, 'ref_key' => $key], ['ref_id' => $id, 'created_at' => now()]);
    }

    /** @return array<string,int> "kind:key" => ref_id */
    private function recordsOf(string $slug): array
    {
        return DB::table('feature_panel_rows')->where('feature_slug', $slug)->whereIn('ref_key', ['section:Games', 'all-games', 'browse-games'])
            ->get()->mapWithKeys(fn ($r) => [$r->kind . ':' . $r->ref_key => (int) $r->ref_id])->sortKeys()->all();
    }

    public function test_the_games_records_become_utd_games_records_and_a_twin_is_not_doubled(): void
    {
        DB::table('feature_panel_rows')->whereIn('feature_slug', ['games', 'games_utd'])->whereIn('ref_key', ['section:Games', 'all-games', 'browse-games'])->delete();
        $this->record('games', 'menu', 'section:Games', 901);
        $this->record('games', 'menu', 'all-games', 902);
        $this->record('games', 'permission', 'browse-games', 903);
        $this->record('games_utd', 'menu', 'section:Games', 901);
        $menuRows = DB::table('admin_menu')->count();
        $permissions = DB::table('admin_permissions')->count();

        $this->migrate();
        $this->migrate();

        $this->assertSame([], $this->recordsOf('games'), 'no record is left under games');
        $this->assertSame(['menu:all-games' => 902, 'menu:section:Games' => 901, 'permission:browse-games' => 903], $this->recordsOf('games_utd'));
        $this->assertSame($menuRows, DB::table('admin_menu')->count(), 'no menu row is touched');
        $this->assertSame($permissions, DB::table('admin_permissions')->count(), 'no permission is touched');
    }
}
