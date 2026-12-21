<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Fold;

use App\Features\FeatureInstaller;
use App\Features\UpgradeTasks;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GamesUtd\Database\UpgradeTasks\SwitchOffTheRetiredGamesModule;
use Modules\GamesUtd\Entities\AllGame;
use Tests\TestCase;

/**
 * The upgrade that moves the games module into UTD Games keeps every row and every coin: the play log
 * (coin_game_users, its archive and its daily totals), the catalogue and the switch of the games tab. The data has
 * several users and games, wins and losses, amounts over 2^31, a negative profit and archived rows.
 */
final class GamesFoldKeepsTheCoinLogTest extends TestCase
{
    use DatabaseTransactions;

    private const TABLES = ['all_games', 'coin_game_users', 'coin_game_users_archive', 'coin_game_users_daily_aggregated'];

    private const TASK = SwitchOffTheRetiredGamesModule::class;

    private string $statuses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statuses = sys_get_temp_dir() . '/games-fold-statuses-' . bin2hex(random_bytes(5)) . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->statuses);
        parent::tearDown();
    }

    /** The columns of a table that exist on this server. */
    private function insert(string $table, array $row): void
    {
        $columns = array_flip(Schema::getColumnListing($table));
        DB::table($table)->insert(array_intersect_key($row, $columns));
    }

    private function buyersData(): void
    {
        $games = [];
        foreach (['ludo-fold', 'fruit-fold', 'crash-fold'] as $i => $name) {
            $games[] = AllGame::create(['name' => $name, 'name_en' => $name . '-en'])->id;
        }
        $users = User::factory()->count(5)->create()->pluck('id')->all();
        $today = now()->startOfDay();
        $yesterday = $today->copy()->subDay();

        $n = 0;
        foreach ($users as $u => $user) {
            foreach ($games as $g => $game) {
                foreach ([[1, 3_000_000_000 + $u * 7 + $g], [0, 1_250 + $u], [1, 40], [0, 9_876_543_210]] as $k => [$type, $coins]) {
                    $n++;
                    $at = $today->copy()->addMinutes($n)->toDateTimeString();
                    $this->insert('coin_game_users', [
                        'user_id' => $user, 'coins' => $coins, 'type' => $type, 'game_id' => (string) $game,
                        'round_id' => 'r-' . $n, 'order_id' => 'o-' . $n, 'app_profit_coins' => $type === 1 ? -($coins % 997) : $coins % 101,
                        'created_at' => $at, 'updated_at' => $at,
                    ]);
                    $old = $yesterday->copy()->addMinutes($n)->toDateTimeString();
                    $this->insert('coin_game_users_archive', [
                        'id' => 9_000_000 + $n, 'user_id' => $user, 'coins' => $coins, 'type' => (string) $type, 'game_id' => $game,
                        'round_id' => 70_000 + $n, 'order_id' => 80_000 + $n, 'app_profit_coins' => $coins % 89,
                        'created_at' => $old, 'updated_at' => $old, 'created_ym' => (int) $yesterday->format('Ym'),
                    ]);
                }
                $this->insert('coin_game_users_daily_aggregated', [
                    'user_id' => $user, 'game_id' => $game, 'date' => $yesterday->toDateString(),
                    'total_played' => 4, 'total_loss' => 9_876_544_460 + $u, 'total_win' => 3_000_000_040 + $u * 7 + $g, 'app_profit' => -12_345 - $u,
                    'created_at' => $yesterday->toDateTimeString(), 'updated_at' => $yesterday->toDateTimeString(),
                ]);
            }
        }
    }

    /** Every table: its row count, the sums of its coin columns, and a hash of every row. */
    private function snapshot(): array
    {
        $out = [];
        foreach (self::TABLES as $table) {
            $columns = Schema::getColumnListing($table);
            sort($columns);
            $rows = DB::table($table)->get()->map(function ($row) use ($columns): string {
                return implode('|', array_map(fn ($c) => $row->{$c} === null ? 'NULL' : (string) $row->{$c}, $columns));
            })->sort()->values()->all();
            $sums = [];
            foreach (['coins', 'app_profit_coins', 'total_loss', 'total_win', 'app_profit'] as $c) {
                if (in_array($c, $columns, true)) {
                    $sums[$c] = (string) DB::table($table)->sum($c);
                }
            }
            $out[$table] = ['rows' => count($rows), 'sums' => $sums, 'hash' => hash('sha256', implode("\n", $rows))];
        }

        return $out;
    }

    /** The module switches of a server that had the games module before 2.3.0. */
    private function buyersStatuses(): void
    {
        $file = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $map = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        $map['Games'] = true;
        file_put_contents($this->statuses, json_encode($map, JSON_PRETTY_PRINT));
        config(['modules.activators.file.statuses-file' => $this->statuses]);
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/GamesUtd/feature.json')), true);
    }

    public function test_the_upgrade_to_2_3_0_keeps_every_row_and_every_coin_of_the_play_log(): void
    {
        $this->buyersData();
        DB::table('app_features')->updateOrInsert(['slug' => 'games'], ['name' => 'Games Feature', 'status' => 1, 'updated_at' => now()]);
        $before = $this->snapshot();
        $this->assertGreaterThanOrEqual(60, $before['coin_game_users']['rows'], 'the buyer data is in');
        $this->assertGreaterThanOrEqual(60, $before['coin_game_users_archive']['rows']);
        $switch = DB::table('app_features')->where('slug', 'games')->value('status');

        // What feature:upgrade does: the pending migrations, then the pending upgrade tasks.
        $this->buyersStatuses();
        DB::table(UpgradeTasks::TABLE)->where(['feature_slug' => 'games_utd', 'task' => self::TASK])->delete();
        $installer = new FeatureInstaller(base_path('Modules'), $this->statuses);
        $migrated = $installer->migrateInstalled('games_utd', $this->manifest(), true);
        $ran = UpgradeTasks::run('games_utd', $this->manifest());

        $this->assertSame([], $migrated, 'no migration of the games runs a second time');
        $this->assertSame(1, $ran[self::TASK] ?? null);
        $this->assertFalse(json_decode((string) file_get_contents($this->statuses), true)['Games']);
        $this->assertSame($before, $this->snapshot(), 'the upgrade changed the play log');
        $this->assertSame($switch, DB::table('app_features')->where('slug', 'games')->value('status'), 'the games tab switch is as it was');
    }

    public function test_removing_the_old_games_after_the_upgrade_is_refused_and_the_coin_tables_stay(): void
    {
        $this->buyersData();
        DB::table('app_features')->updateOrInsert(['slug' => 'games'], ['name' => 'Games Feature', 'status' => 1, 'updated_at' => now()]);
        $before = $this->snapshot();
        $switch = DB::table('app_features')->where('slug', 'games')->value('status');

        // Refused by name whatever state the old module is in.
        $checks = \App\Features\RemovalChecks::run('games', ['slug' => 'games']);
        $this->assertNotEmpty(array_filter($checks['blockers'], fn ($b) => str_contains($b, 'part of UTD Games since 2.3.0')));
        $this->assertSame([], array_values(array_filter(\App\Features\RemovalChecks::run('games_utd', ['slug' => 'games_utd'])['blockers'], fn ($b) => str_contains($b, 'part of UTD Games'))), 'removing UTD Games itself is not refused by this check');

        $exit = \Illuminate\Support\Facades\Artisan::call('feature:remove', ['feature' => 'games', '--apply' => true, '--force' => true]);

        $this->assertSame(1, $exit, \Illuminate\Support\Facades\Artisan::output());
        $this->assertSame($before, $this->snapshot(), 'the coin tables are as they were');
        $this->assertSame($switch, DB::table('app_features')->where('slug', 'games')->value('status'), 'the games tab switch is as it was');
    }

    public function test_every_games_migration_is_known_to_the_server_so_none_runs_again(): void
    {
        $names = collect(glob(base_path('Modules/GamesUtd/Database/Migrations/*.php')))->map(fn ($f) => basename($f, '.php'))->all();
        $this->assertContains('2023_12_24_121341_create_coin_game_users_table', $names);
        $this->assertContains('2025_09_01_115728_create_coin_game_users_archive_table', $names);

        $this->assertSame([], array_values(array_diff($names, DB::table('migrations')->pluck('migration')->all())));
    }

    public function test_the_task_does_nothing_on_a_server_without_the_old_module_and_nothing_twice(): void
    {
        file_put_contents($this->statuses, json_encode(['GamesUtd' => true, 'Wallet' => true]));
        config(['modules.activators.file.statuses-file' => $this->statuses]);

        $this->assertSame(0, (new SwitchOffTheRetiredGamesModule())->run());
        $this->assertSame(['GamesUtd' => true, 'Wallet' => true], json_decode((string) file_get_contents($this->statuses), true));

        $this->buyersStatuses();
        $this->assertSame(1, (new SwitchOffTheRetiredGamesModule())->run());
        $this->assertSame(0, (new SwitchOffTheRetiredGamesModule())->run());
    }
}
