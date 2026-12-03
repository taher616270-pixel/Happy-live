<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Purchases;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The default of coin_logs.user_type was stored as `AppModelsUser` (the schema builder does not escape the backslashes of the class it was given). The repair puts the default
 * right and the rows that took it back to the class, copying them first so down() can put them back. The database here is given the broken default and two such rows,
 * committed (DDL), and is put back as it was at the end.
 */
class CoinLogsUserTypeDefaultIsTheClassTest extends TestCase
{
    private const BACKUP = 'f_payment_gateways__coin_log_type_backup';

    private const FILE = 'Modules/PaymentGateways/Database/Migrations/2026_11_12_300000_payment_gateways_coin_logs_user_type_default_is_the_class.php';

    private ?string $originalDefault = null;

    private bool $originalNullable = false;

    private bool $nullable = false;

    /** @var list<int> */
    private array $ids = [];

    /** the table as a migrated database holds it (the install ran this very repair on a broken default): the class ends with it put back as it was */
    private ?string $backupDdl = null;

    /** @var list<array<string, mixed>> */
    private array $backupRows = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('coin_logs') || ! Schema::hasColumn('coin_logs', 'user_type')) {
            $this->markTestSkipped('needs coin_logs.user_type');
        }
        [$this->originalDefault, $this->originalNullable] = $this->column();
        // NOT NULL as a migrated database has it, unless the database holds a row with no type (another class's, a fixture's): that column cannot be made NOT NULL and the test
        // must not be the one that fails for it
        $this->nullable = $this->originalNullable || DB::table('coin_logs')->whereNull('user_type')->exists();
        $this->setColumn('AppModelsUser', $this->nullable);
        if (Schema::hasTable(self::BACKUP)) {
            $this->backupDdl = (string) ((array) DB::selectOne('SHOW CREATE TABLE `' . self::BACKUP . '`'))['Create Table'];
            $this->backupRows = DB::table(self::BACKUP)->get()->map(fn ($r) => (array) $r)->all();
        }
        Schema::dropIfExists(self::BACKUP);
        $this->ids[] = $this->row('AppModelsUser', 11);
        $this->ids[] = $this->row('AppModelsUser', 12);
        $this->ids[] = $this->row(User::class, 13);
    }

    protected function tearDown(): void
    {
        DB::table('coin_logs')->whereIn('id', $this->ids)->delete();
        DB::table('coin_logs')->where('user_id', 987655)->delete();
        Schema::dropIfExists(self::BACKUP);
        if (Schema::hasTable('coin_logs') && Schema::hasColumn('coin_logs', 'user_type')) {
            $this->setColumn($this->originalDefault, $this->originalNullable);
        }
        if ($this->backupDdl !== null) {
            DB::statement($this->backupDdl);
            foreach (array_chunk($this->backupRows, 500) as $chunk) {
                DB::table(self::BACKUP)->insert($chunk);
            }
            $this->backupDdl = null;
            $this->backupRows = [];
        }
        parent::tearDown();
    }

    /** @return array{0: ?string, 1: bool} */
    private function column(): array
    {
        $row = DB::selectOne("SELECT COLUMN_DEFAULT AS d, IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coin_logs' AND COLUMN_NAME = 'user_type'");

        return [$row->d === null ? null : (string) $row->d, $row->n === 'YES'];
    }

    private function setColumn(?string $default, bool $nullable): void
    {
        DB::statement('ALTER TABLE coin_logs MODIFY user_type VARCHAR(255) ' . ($nullable ? 'NULL' : 'NOT NULL') . ($default === null ? ($nullable ? ' DEFAULT NULL' : '') : ' DEFAULT ' . DB::getPdo()->quote($default)));
    }

    private function row(string $type, int $coins): int
    {
        return (int) DB::table('coin_logs')->insertGetId(['user_id' => 987654, 'user_type' => $type, 'obtained_coins' => $coins, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function migration(): object
    {
        return require base_path(self::FILE);
    }

    public function test_a_row_written_without_a_type_while_the_batches_run_already_takes_the_class(): void
    {
        // the first UPDATE of the batches is the moment: a purchase (the Stripe one writes no type) lands here. The default must already be the class, or the row stays broken
        // when the repair is over (a row inserted after the last look of the loop is never looked at again)
        $seen = null;
        $busy = false;
        $late = 0;
        DB::beforeExecuting(function (string $query) use (&$seen, &$busy, &$late) {
            if (! $busy && $seen === null && str_starts_with(strtolower(ltrim($query)), 'update `coin_logs`')) {
                $busy = true;
                $late = (int) DB::table('coin_logs')->insertGetId(['user_id' => 987654, 'obtained_coins' => 77, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $seen = DB::table('coin_logs')->where('id', $late)->value('user_type');
                $busy = false;
            }
        });

        $this->migration()->up();
        $this->ids[] = $late;

        $this->assertNotSame(0, $late, 'the batches ran');
        $this->assertSame(User::class, $seen, 'at the first batch the default is already the class');
        $this->assertSame(User::class, DB::table('coin_logs')->where('id', $late)->value('user_type'));
    }

    public function test_both_waits_of_the_session_are_five_seconds_while_it_runs_and_are_put_back(): void
    {
        $before = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS m, @@SESSION.innodb_lock_wait_timeout AS r');
        DB::statement('SET SESSION lock_wait_timeout = 31536000');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        $during = [];
        DB::beforeExecuting(function (string $query) use (&$during) {
            if ($during === [] && str_starts_with(strtolower(ltrim($query)), 'update `coin_logs`')) {
                $during = ['m' => 'pending'];
            }
        });
        DB::listen(function ($q) use (&$during) {
            if ($during === ['m' => 'pending'] && str_starts_with(strtolower(ltrim($q->sql)), 'update `coin_logs`')) {
                $row = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS m, @@SESSION.innodb_lock_wait_timeout AS r');
                $during = [(int) $row->m, (int) $row->r];
            }
        });

        try {
            $this->migration()->up();

            $this->assertSame([5, 5], $during, 'the metadata lock and the row lock wait 5 seconds while the batches run');
            $after = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS m, @@SESSION.innodb_lock_wait_timeout AS r');
            $this->assertSame([31536000, 50], [(int) $after->m, (int) $after->r], 'and both are put back as they were');
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . (int) $before->m);
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . (int) $before->r);
        }
    }

    public function test_the_default_becomes_the_class_and_the_broken_rows_follow_with_a_copy_to_come_back_from(): void
    {
        $this->assertSame('AppModelsUser', $this->column()[0], 'the database starts with the broken default');

        $this->migration()->up();

        $this->assertSame(User::class, $this->column()[0], 'the default is the class, the backslashes as the class has them');
        $this->assertSame($this->nullable, $this->column()[1], 'the column keeps the NULL rule it had');
        $this->assertSame([User::class, User::class, User::class], DB::table('coin_logs')->whereIn('id', $this->ids)->orderBy('id')->pluck('user_type')->all());
        $this->assertSame(0, DB::table('coin_logs')->where('user_type', 'AppModelsUser')->count());
        $copy = DB::table(self::BACKUP)->orderBy('id')->get();
        $this->assertSame([0, $this->ids[0], $this->ids[1]], $copy->pluck('id')->map(fn ($i) => (int) $i)->all(), 'the two broken rows and the row that keeps the old default');
        $this->assertSame('AppModelsUser', $copy[0]->old_default);
        $this->assertSame(['AppModelsUser', 'AppModelsUser'], [$copy[1]->user_type, $copy[2]->user_type]);

        // a row written without a type now takes the class
        $id = (int) DB::table('coin_logs')->insertGetId(['user_id' => 987654, 'obtained_coins' => 14, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->ids[] = $id;
        $this->assertSame(User::class, DB::table('coin_logs')->where('id', $id)->value('user_type'));
    }

    public function test_running_it_again_changes_nothing_and_down_puts_the_rows_and_the_default_back(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(3, DB::table(self::BACKUP)->count(), 'the copy is not doubled');
        $this->assertSame(User::class, $this->column()[0]);

        $this->migration()->down();

        $this->assertSame('AppModelsUser', $this->column()[0], 'the default is back as it was');
        $this->assertSame(['AppModelsUser', 'AppModelsUser', User::class], DB::table('coin_logs')->whereIn('id', $this->ids)->orderBy('id')->pluck('user_type')->all(), 'the broken rows are back, the row that was already the class is not touched');
        $this->assertTrue(Schema::hasTable(self::BACKUP), 'the copy is kept');
    }

    public function test_more_rows_than_one_batch_are_all_repaired_copied_and_brought_back_by_down(): void
    {
        // 5003 broken rows in all: a batch is 5000, so the loop must go on to the next ones
        $now = now()->toDateTimeString();
        foreach (array_chunk(range(1, 5001), 1000) as $chunk) {
            DB::table('coin_logs')->insert(array_map(fn (int $i) => ['user_id' => 987655, 'user_type' => 'AppModelsUser', 'obtained_coins' => $i, 'status' => 1, 'created_at' => $now, 'updated_at' => $now], $chunk));
        }

        $this->migration()->up();

        $this->assertSame(0, DB::table('coin_logs')->where('user_type', 'AppModelsUser')->count(), 'not one row is left broken');
        $this->assertSame(5001, DB::table('coin_logs')->where('user_id', 987655)->where('user_type', User::class)->count());
        $this->assertSame(5004, DB::table(self::BACKUP)->count(), 'the 5001, the two of the setUp and the row of the old default');

        $this->migration()->down();

        $this->assertSame(5001, DB::table('coin_logs')->where('user_id', 987655)->where('user_type', 'AppModelsUser')->count(), 'all of them are back');
        DB::table('coin_logs')->where('user_id', 987655)->delete();
    }

    public function test_a_database_that_is_already_right_is_left_alone_and_makes_no_copy(): void
    {
        $this->setColumn(User::class, $this->nullable);
        DB::table('coin_logs')->whereIn('id', $this->ids)->update(['user_type' => User::class]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasTable(self::BACKUP));
        $this->assertSame(User::class, $this->column()[0]);
    }

    public function test_a_column_with_no_default_as_on_a_fresh_database_keeps_none_and_its_nullability(): void
    {
        $this->setColumn(null, true);
        DB::table('coin_logs')->whereIn('id', $this->ids)->update(['user_type' => User::class]);

        $this->migration()->up();

        $this->assertSame([null, true], $this->column());
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }
}
