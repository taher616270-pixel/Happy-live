<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature;

use App\Features\FeatureInstaller;
use App\Features\FeatureInstallRefused;
use App\Models\User;
use App\Support\UserColumns;
use App\Support\UserSettingColumns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * users.dress_4 (the halo on the mic, ware type 21) is dead: the migration copies every id that holds a value to a backup, checks the copy
 * and drops the column. The tests build the old shape (the column with values on real users), not a cleaned-up one.
 */
final class DropDress4Test extends TestCase
{
    private const NAME = '2026_11_07_100000_drop_the_dead_users_dress_4_column';

    private const BACKUP = 'f_mall__users_dress4_backup_20261107';

    /** @var list<int> */
    private array $users = [];

    private bool $hadTheColumn = true;

    protected function tearDown(): void
    {
        if ($this->users !== [] && Schema::hasTable('users')) {
            DB::table('users')->whereIn('id', $this->users)->delete();
        }
        // the class leaves users as it found them: the column is put back (or taken away) to match, whatever the migration did
        if (! $this->hadTheColumn && Schema::hasColumn('users', 'dress_4')) {
            DB::statement('ALTER TABLE `users` DROP COLUMN `dress_4`');
        } elseif ($this->hadTheColumn && ! Schema::hasColumn('users', 'dress_4')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `dress_4` int(10) unsigned DEFAULT NULL');
        }
        Schema::dropIfExists(self::BACKUP);
        UserColumns::flush();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->hadTheColumn = Schema::hasColumn('users', 'dress_4');
    }

    private function migration(): object
    {
        return require base_path('Modules/Mall/Database/Migrations/' . self::NAME . '.php');
    }

    /** a database as the old store left it: the column is there, and the given users hold the given values */
    private function oldDatabase(array $values): array
    {
        Schema::dropIfExists(self::BACKUP);
        if (! Schema::hasColumn('users', 'dress_4')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `dress_4` int(10) unsigned DEFAULT NULL');
        }
        $ids = [];
        foreach ($values as $value) {
            $user = User::factory()->create();
            $this->users[] = $ids[] = (int) $user->id;
            DB::table('users')->where('id', $user->id)->update(['dress_4' => $value]);
        }
        UserColumns::flush();

        return $ids;
    }

    public function test_users_who_hold_a_value_are_copied_then_the_column_goes(): void
    {
        [$a, $b, $c, $d] = $this->oldDatabase([7, 0, null, 9]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('users', 'dress_4'));
        $this->assertSame([$a => 7, $d => 9], DB::table(self::BACKUP)->whereIn('id', [$a, $b, $c, $d])->orderBy('id')->pluck('dress_4', 'id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, DB::table(self::BACKUP)->whereIn('id', [$a, $b, $c, $d])->count(), 'a user with 0 or NULL is not in the backup');
    }

    public function test_nobody_holds_a_value_so_there_is_no_backup_and_the_column_goes(): void
    {
        $this->oldDatabase([null, 0]);
        DB::table('users')->update(['dress_4' => null]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('users', 'dress_4'));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_a_second_run_changes_nothing_and_a_database_without_the_column_is_left_alone(): void
    {
        [$a] = $this->oldDatabase([5]);

        $this->migration()->up();
        $rows = DB::table(self::BACKUP)->count();
        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('users', 'dress_4'));
        $this->assertSame($rows, DB::table(self::BACKUP)->count());
        $this->assertSame(5, (int) DB::table(self::BACKUP)->where('id', $a)->value('dress_4'));
    }

    public function test_a_backup_that_does_not_hold_a_value_stops_the_drop(): void
    {
        [$a] = $this->oldDatabase([5]);
        Schema::create(self::BACKUP, function ($t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedInteger('dress_4');
        });
        DB::table(self::BACKUP)->insert(['id' => $a, 'dress_4' => 99]);

        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn('users', 'dress_4'), 'the column stays while the copy is not the same');
        $this->assertSame(5, (int) DB::table('users')->where('id', $a)->value('dress_4'));
    }

    public function test_the_migration_is_a_listed_legacy_one_and_the_scan_would_refuse_it_otherwise(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Mall/feature.json')), true);
        $this->assertContains(self::NAME, $manifest['slots']['data']['legacy_migrations']);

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
                $pending = $installer->migrateInstalled('mall', $manifest, false);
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
