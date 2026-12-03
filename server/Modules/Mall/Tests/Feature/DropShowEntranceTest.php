<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature;

use App\Features\FeatureInstaller;
use App\Features\FeatureInstallRefused;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * user_settings.show_entrance is dead: the migration copies every row whose value is not 1 to a backup, checks the copy and drops the column.
 * The tests build the old shape (the column, with values on real settings rows), not a cleaned-up one.
 */
final class DropShowEntranceTest extends TestCase
{
    private const NAME = '2026_11_07_110000_drop_the_dead_entrance_switch_of_user_settings';

    private const BACKUP = 'f_mall__user_settings_entrance_backup_20261107';

    /** @var list<int> */
    private array $users = [];

    /** the backup table as the database had it (its CREATE statement), false = it was not there; null = not looked at yet */
    private string|false|null $backupAsFound = null;

    protected function tearDown(): void
    {
        if ($this->users !== [] && Schema::hasTable('user_settings')) {
            DB::table('user_settings')->whereIn('user_id', $this->users)->delete();
            DB::table('users')->whereIn('id', $this->users)->delete();
        }
        Schema::dropIfExists(self::BACKUP);
        // a table the database already had comes back as it was: the class-end restore of the shared test database needs it to be there
        if (is_string($this->backupAsFound)) {
            DB::statement($this->backupAsFound);
        }
        // the drop is a DDL (it commits, nothing rolls it back) and the column belongs to the feature that registered the switch: a test database
        // that stays without it breaks every later test that creates a user (the model writes show_entrance on the settings row), and one that an
        // older run already left without it is healed here. The column is put back whenever a switch of that name is registered.
        if (\App\Support\EffectSwitches::has('show_entrance') && Schema::hasTable('user_settings') && ! Schema::hasColumn('user_settings', 'show_entrance')) {
            DB::statement('ALTER TABLE `user_settings` ADD COLUMN `show_entrance` tinyint(1) DEFAULT 1');
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Mall/Database/Migrations/' . self::NAME . '.php');
    }

    /** a database as the old store left it: the column is there, and the given users hold the given values; returns settings id by user */
    private function oldDatabase(array $values): array
    {
        $this->backupAsFound ??= Schema::hasTable(self::BACKUP) ? (string) DB::selectOne('SHOW CREATE TABLE `' . self::BACKUP . '`')->{'Create Table'} : false;
        Schema::dropIfExists(self::BACKUP);
        if (! Schema::hasColumn('user_settings', 'show_entrance')) {
            DB::statement('ALTER TABLE `user_settings` ADD COLUMN `show_entrance` tinyint(1) DEFAULT 1');
        }
        $ids = [];
        foreach ($values as $value) {
            $user = User::factory()->create();
            $this->users[] = (int) $user->id;
            $ids[] = (int) DB::table('user_settings')->insertGetId(['user_id' => $user->id, 'show_entrance' => $value]);
        }

        return $ids;
    }

    public function test_rows_whose_value_is_not_one_are_copied_then_the_column_goes(): void
    {
        [$a, $b, $c, $d] = $this->oldDatabase([0, 1, null, 0]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('user_settings', 'show_entrance'));
        $copy = DB::table(self::BACKUP)->whereIn('id', [$a, $b, $c, $d])->orderBy('id')->get();
        $this->assertSame([$a, $c, $d], $copy->pluck('id')->map(fn ($v) => (int) $v)->all(), 'a row holding 1 is not in the backup');
        $this->assertSame([0, null, 0], $copy->pluck('show_entrance')->map(fn ($v) => $v === null ? null : (int) $v)->all());
        $this->assertSame($this->users[0], (int) $copy->first()->user_id);
    }

    public function test_nobody_holds_another_value_so_there_is_no_backup_and_the_column_goes(): void
    {
        $this->oldDatabase([1, 1]);
        DB::table('user_settings')->update(['show_entrance' => 1]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('user_settings', 'show_entrance'));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_a_database_without_the_column_is_left_alone(): void
    {
        $this->oldDatabase([1]);
        DB::statement('ALTER TABLE `user_settings` DROP COLUMN `show_entrance`');

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('user_settings', 'show_entrance'));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        [$a] = $this->oldDatabase([0]);

        $this->migration()->up();
        $rows = DB::table(self::BACKUP)->count();
        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('user_settings', 'show_entrance'));
        $this->assertSame($rows, DB::table(self::BACKUP)->count());
        $this->assertSame(0, (int) DB::table(self::BACKUP)->where('id', $a)->value('show_entrance'));
    }

    public function test_a_backup_that_does_not_hold_the_value_stops_the_drop_and_says_the_step(): void
    {
        [$a] = $this->oldDatabase([0]);
        Schema::create(self::BACKUP, function ($t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->tinyInteger('show_entrance')->nullable();
        });
        DB::table(self::BACKUP)->insert(['id' => $a, 'user_id' => $this->users[0], 'show_entrance' => 1]);

        Log::spy();
        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn('user_settings', 'show_entrance'), 'the column stays while the copy is not the same');
        $this->assertSame(0, (int) DB::table('user_settings')->where('id', $a)->value('show_entrance'));
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($m) => str_contains($m, 'Nothing was changed') && str_contains($m, 'feature:upgrade mall'));
    }

    public function test_the_migration_is_a_listed_legacy_one_and_the_backup_table_is_declared(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Mall/feature.json')), true);
        $this->assertContains(self::NAME, $manifest['slots']['data']['legacy_migrations']);
        $this->assertContains(self::BACKUP, $manifest['slots']['data']['tables']);

        $up = \App\Features\MigrationScanner::upSource((string) file_get_contents(base_path('Modules/Mall/Database/Migrations/' . self::NAME . '.php')));
        $this->assertNotNull(\App\Features\MigrationScanner::destructive($up), 'a drop: only the legacy list lets feature:upgrade run it');
    }

    public function test_feature_upgrade_accepts_the_migration(): void
    {
        $ran = DB::table('migrations')->where('migration', self::NAME)->exists();
        DB::table('migrations')->where('migration', self::NAME)->delete();
        try {
            $manifest = json_decode((string) file_get_contents(base_path('Modules/Mall/feature.json')), true);
            $installer = new FeatureInstaller(base_path('Modules'), base_path('modules_statuses.json'));
            try {
                $pending = $installer->migrateInstalled('mall', $manifest, true);
            } catch (FeatureInstallRefused $e) {
                $this->fail('feature:upgrade refuses the store migrations: ' . $e->getMessage());
            }
            $this->assertContains(self::NAME, $pending);
        } finally {
            if ($ran) {
                DB::table('migrations')->insert(['migration' => self::NAME, 'batch' => (int) DB::table('migrations')->max('batch')]);
            }
        }
    }
}
