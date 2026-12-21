<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Features\FeatureInstaller;
use App\Features\FeatureInstallRefused;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * feature:upgrade refuses a migration that renames or drops. The catalogue column reaches screen_mode by an additive
 * migration that passes that scan and copies the old values; the next one drops in_room only when every value was
 * copied, and keeps a backup table.
 */
final class GamesScreenModeUpgradeTest extends TestCase
{
    private const NEW = '2026_11_06_210000_all_games_screen_mode_copies_the_in_room_column';

    private const DROP = '2026_11_06_220000_all_games_drops_the_old_screen_flag_column';

    private const BACKUP = 'f_games__screen_flag_backup_20261106';

    private const NAMES = ['upg-screen-a', 'upg-screen-b', 'upg-screen-c'];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists(self::BACKUP);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::BACKUP);
        DB::table('all_games')->whereIn('name', self::NAMES)->delete();
        if (Schema::hasColumn('all_games', 'in_room')) {
            Schema::table('all_games', fn ($t) => $t->dropColumn('in_room'));
        }
        if (! Schema::hasColumn('all_games', 'screen_mode')) {
            Schema::table('all_games', fn ($t) => $t->integer('screen_mode')->default(0));
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/GamesUtd/Database/Migrations/' . self::NEW . '.php');
    }

    private function dropper(): object
    {
        return require base_path('Modules/GamesUtd/Database/Migrations/' . self::DROP . '.php');
    }

    /** The database of a server that never ran these migrations: in_room is there, screen_mode is not. */
    private function oldDatabase(): void
    {
        if (Schema::hasColumn('all_games', 'screen_mode')) {
            Schema::table('all_games', fn ($t) => $t->dropColumn('screen_mode'));
        }
        if (! Schema::hasColumn('all_games', 'in_room')) {
            Schema::table('all_games', fn ($t) => $t->integer('in_room')->default(0));
        }
        foreach ([0, 1, 2] as $i => $mode) {
            DB::table('all_games')->insert(['name' => self::NAMES[$i], 'name_en' => self::NAMES[$i], 'is_enable' => 1, 'type' => 0, 'url' => 'https://games.invalid/x', 'in_room' => $mode]);
        }
    }

    /** @return array<string,int> */
    private function modes(): array
    {
        return DB::table('all_games')->whereIn('name', self::NAMES)->pluck('screen_mode', 'name')->map(fn ($v) => (int) $v)->all();
    }

    public function test_feature_upgrade_accepts_every_games_migration_a_buyer_has_not_run_yet(): void
    {
        $names = collect(glob(base_path('Modules/GamesUtd/Database/Migrations/2026_11_06_*.php')))->map(fn ($f) => basename($f, '.php'))->all();
        $this->assertContains(self::NEW, $names);
        $this->assertContains(self::DROP, $names);
        $ran = DB::table('migrations')->whereIn('migration', $names)->pluck('migration')->all();
        DB::table('migrations')->whereIn('migration', $names)->delete();
        try {
            $manifest = json_decode((string) file_get_contents(base_path('Modules/GamesUtd/feature.json')), true);
            $installer = new FeatureInstaller(base_path('Modules'), base_path('modules_statuses.json'));
            try {
                $pending = $installer->migrateInstalled('games_utd', $manifest, false);
            } catch (FeatureInstallRefused $e) {
                $this->fail('feature:upgrade refuses the games migrations: ' . $e->getMessage());
            }
            $this->assertContains(self::NEW, $pending);
        } finally {
            foreach ($ran as $m) {
                DB::table('migrations')->insert(['migration' => $m, 'batch' => (int) DB::table('migrations')->max('batch')]);
            }
        }
    }

    public function test_an_old_database_gets_screen_mode_with_the_values_of_in_room(): void
    {
        $this->oldDatabase();

        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn('all_games', 'screen_mode'));
        $this->assertSame(['upg-screen-a' => 0, 'upg-screen-b' => 1, 'upg-screen-c' => 2], $this->modes());
        $this->assertTrue(Schema::hasColumn('all_games', 'in_room'), 'the old column is left for a migration of its own');
    }

    public function test_a_database_that_has_both_columns_keeps_what_screen_mode_already_holds(): void
    {
        $this->oldDatabase();
        $this->migration()->up();
        DB::table('all_games')->where('name', 'upg-screen-b')->update(['screen_mode' => 2]);

        $this->migration()->up();

        $this->assertSame(['upg-screen-a' => 0, 'upg-screen-b' => 2, 'upg-screen-c' => 2], $this->modes());
    }

    public function test_a_database_that_has_screen_mode_only_is_left_alone(): void
    {
        $this->oldDatabase();
        $this->migration()->up();
        Schema::table('all_games', fn ($t) => $t->dropColumn('in_room'));
        DB::table('all_games')->where('name', 'upg-screen-a')->update(['screen_mode' => 1]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(['upg-screen-a' => 1, 'upg-screen-b' => 1, 'upg-screen-c' => 2], $this->modes());
        $this->assertFalse(Schema::hasColumn('all_games', 'in_room'));
    }

    public function test_the_drop_keeps_the_values_in_a_backup_and_removes_the_column(): void
    {
        $this->oldDatabase();
        $this->migration()->up();

        $this->dropper()->up();

        $this->assertFalse(Schema::hasColumn('all_games', 'in_room'));
        $this->assertSame(['upg-screen-a' => 0, 'upg-screen-b' => 1, 'upg-screen-c' => 2], $this->modes());
        $ids = DB::table('all_games')->whereIn('name', self::NAMES)->pluck('id', 'name');
        $this->assertSame(
            [(int) $ids['upg-screen-b'] => 1, (int) $ids['upg-screen-c'] => 2],
            DB::table(self::BACKUP)->whereIn('id', $ids->values())->pluck('in_room', 'id')->map(fn ($v) => (int) $v)->all()
        );
    }

    public function test_a_value_that_screen_mode_does_not_hold_stops_the_drop_with_an_error(): void
    {
        $this->oldDatabase();
        $this->migration()->up();
        DB::table('all_games')->where('name', 'upg-screen-c')->update(['screen_mode' => 0]);
        Log::spy();

        $this->dropper()->up();

        Log::shouldHaveReceived('error')->once();
        $this->assertTrue(Schema::hasColumn('all_games', 'in_room'), 'a value not copied is never dropped');
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_the_drop_does_nothing_on_a_database_without_the_column(): void
    {
        $this->oldDatabase();
        $this->migration()->up();
        Schema::table('all_games', fn ($t) => $t->dropColumn('in_room'));
        Log::spy();

        $this->dropper()->up();

        Log::shouldNotHaveReceived('error');
        $this->assertFalse(Schema::hasTable(self::BACKUP));
        $this->assertSame(['upg-screen-a' => 0, 'upg-screen-b' => 1, 'upg-screen-c' => 2], $this->modes());
    }

    public function test_the_drop_run_twice_gives_the_same_result(): void
    {
        $this->oldDatabase();
        $this->migration()->up();

        $this->dropper()->up();
        $backup = DB::table(self::BACKUP)->count();
        $this->dropper()->up();

        $this->assertFalse(Schema::hasColumn('all_games', 'in_room'));
        $this->assertSame($backup, DB::table(self::BACKUP)->count());
        $this->assertSame(['upg-screen-a' => 0, 'upg-screen-b' => 1, 'upg-screen-c' => 2], $this->modes());
    }

    public function test_feature_upgrade_runs_both_migrations_on_an_old_database_and_ends_without_in_room(): void
    {
        $names = [self::NEW, self::DROP];
        $this->oldDatabase();
        DB::table('migrations')->whereIn('migration', $names)->delete();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/GamesUtd/feature.json')), true);
        $installer = new FeatureInstaller(base_path('Modules'), base_path('modules_statuses.json'));

        $ran = $installer->migrateInstalled('games_utd', $manifest, true);

        $this->assertSame($names, array_values(array_intersect($ran, $names)));
        $this->assertFalse(Schema::hasColumn('all_games', 'in_room'));
        $this->assertSame(['upg-screen-a' => 0, 'upg-screen-b' => 1, 'upg-screen-c' => 2], $this->modes());
        $this->assertSame(2, DB::table(self::BACKUP)->whereIn('id', DB::table('all_games')->whereIn('name', self::NAMES)->pluck('id'))->count());
    }
}
