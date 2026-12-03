<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature\Migrations;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Owner 2026-11-14: the flowers are removed. The migration saves every non-zero value, drops users.flowers and users.flowers_value, skips when they
 * are gone, and down() puts them back. ALTER TABLE commits by itself in MySQL, so this test does not use a transaction: it adds the columns when the
 * test database has none, and leaves the table the way it found it.
 */
final class DropTheFlowersColumnsMigrationTest extends TestCase
{
    private const BACKUP = 'f_gifts__flowers_backup_20261114';

    private bool $hadFlowers = false;

    private bool $hadValue = false;

    /** the backup table as the database held it before the test (a server prepared from a copy of live data carries one): its DDL and rows, put back at the end */
    private ?string $backupDdl = null;

    /** @var list<array<string, mixed>> */
    private array $backupRows = [];

    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('users')) {
            $this->markTestSkipped('users table missing');
        }
        $this->hadFlowers = Schema::hasColumn('users', 'flowers');
        $this->hadValue = Schema::hasColumn('users', 'flowers_value');
        $this->addColumns();
        if (Schema::hasTable(self::BACKUP)) {
            $this->backupDdl = (string) (((array) DB::selectOne('SHOW CREATE TABLE `' . self::BACKUP . '`'))['Create Table'] ?? '');
            $this->backupRows = DB::table(self::BACKUP)->get()->map(fn ($r) => (array) $r)->all();
        }
        Schema::dropIfExists(self::BACKUP);
    }

    protected function tearDown(): void
    {
        if ($this->userIds !== [] && Schema::hasTable('users')) {
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        Schema::dropIfExists(self::BACKUP);
        if (! $this->hadFlowers && Schema::hasColumn('users', 'flowers')) {
            DB::statement('ALTER TABLE `users` DROP COLUMN `flowers`');
        }
        if (! $this->hadValue && Schema::hasColumn('users', 'flowers_value')) {
            DB::statement('ALTER TABLE `users` DROP COLUMN `flowers_value`');
        }
        $this->addColumnsIfHad();
        if ($this->backupDdl !== null && $this->backupDdl !== '' && ! Schema::hasTable(self::BACKUP)) {
            DB::statement($this->backupDdl);
            foreach (array_chunk($this->backupRows, 500) as $chunk) {
                DB::table(self::BACKUP)->insert($chunk);
            }
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Gifts/Database/Migrations/2026_11_14_300000_drop_the_flowers_columns_of_the_users.php');
    }

    private function addColumns(): void
    {
        if (! Schema::hasColumn('users', 'flowers')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `flowers` bigint(20) unsigned DEFAULT 0');
        }
        if (! Schema::hasColumn('users', 'flowers_value')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `flowers_value` decimal(20,4) DEFAULT 0.0000');
        }
    }

    private function addColumnsIfHad(): void
    {
        if ($this->hadFlowers && ! Schema::hasColumn('users', 'flowers')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `flowers` bigint(20) unsigned DEFAULT 0');
        }
        if ($this->hadValue && ! Schema::hasColumn('users', 'flowers_value')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `flowers_value` decimal(20,4) DEFAULT 0.0000');
        }
    }

    private function user(int|string|null $flowers, string $value): int
    {
        $id = (int) User::factory()->create()->id;
        $this->userIds[] = $id;
        DB::table('users')->where('id', $id)->update(['flowers' => $flowers, 'flowers_value' => $value]);

        return $id;
    }

    public function test_it_saves_the_non_zero_values_then_drops_both_columns(): void
    {
        $rich = $this->user(7, '12.5000');
        $onlyValue = $this->user(0, '3.2500');
        $zero = $this->user(0, '0.0000');

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('users', 'flowers'));
        $this->assertFalse(Schema::hasColumn('users', 'flowers_value'));
        $this->assertTrue(Schema::hasTable(self::BACKUP));

        $saved = DB::table(self::BACKUP)->whereIn('id', [$rich, $onlyValue, $zero])->get()->keyBy('id');
        $this->assertSame(7, (int) $saved[$rich]->flowers);
        $this->assertEquals(12.5, (float) $saved[$rich]->flowers_value);
        $this->assertEquals(3.25, (float) $saved[$onlyValue]->flowers_value);
        $this->assertFalse($saved->has($zero), 'a user who holds nothing is not copied');
    }

    public function test_a_second_run_skips_and_keeps_the_copy(): void
    {
        $id = $this->user(5, '1.0000');

        $this->migration()->up();
        $before = DB::table(self::BACKUP)->orderBy('id')->get()->all();
        $this->migration()->up();

        $this->assertEquals($before, DB::table(self::BACKUP)->orderBy('id')->get()->all());
        $this->assertSame(5, (int) DB::table(self::BACKUP)->where('id', $id)->value('flowers'));
        $this->assertFalse(Schema::hasColumn('users', 'flowers'));
    }

    public function test_a_server_that_never_had_the_columns_is_untouched(): void
    {
        $this->migration()->up();
        Schema::dropIfExists(self::BACKUP);

        $this->migration()->up();

        $this->assertFalse(Schema::hasTable(self::BACKUP), 'no column, nothing to save, no table made');
    }

    public function test_a_column_left_alone_is_dropped_and_its_values_saved(): void
    {
        $id = $this->user(9, '4.0000');
        DB::statement('ALTER TABLE `users` DROP COLUMN `flowers_value`');

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('users', 'flowers'));
        $this->assertSame(9, (int) DB::table(self::BACKUP)->where('id', $id)->value('flowers'));
        $this->assertNull(DB::table(self::BACKUP)->where('id', $id)->value('flowers_value'));
    }

    public function test_down_puts_the_columns_and_their_values_back(): void
    {
        $id = $this->user(11, '8.7500');
        $this->migration()->up();

        $this->migration()->down();

        $this->assertTrue(Schema::hasColumn('users', 'flowers'));
        $this->assertTrue(Schema::hasColumn('users', 'flowers_value'));
        $row = DB::table('users')->where('id', $id)->first();
        $this->assertSame(11, (int) $row->flowers);
        $this->assertEquals(8.75, (float) $row->flowers_value);

        $this->migration()->down();
        $this->assertSame(11, (int) DB::table('users')->where('id', $id)->value('flowers'), 'down twice gives the same');
    }

    public function test_the_edges_survive_the_backup_and_down_letter_for_letter(): void
    {
        $max = $this->user('18446744073709551615', '9999999999999999.9999');
        $negative = $this->user(0, '-1.5000');
        $nullFlowers = $this->user(null, '5.0000');

        $this->migration()->up();

        // the backup columns are as wide as the source ones
        $type = fn (string $c) => strtolower((string) DB::selectOne('SELECT COLUMN_TYPE AS t FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [self::BACKUP, $c])->t);
        $this->assertSame('bigint unsigned', preg_replace('/\(\d+\)/', '', $type('flowers')));
        $this->assertSame('decimal(20,4)', $type('flowers_value'));

        $saved = DB::table(self::BACKUP)->whereIn('id', [$max, $negative, $nullFlowers])->get()->keyBy('id');
        $this->assertCount(3, $saved, 'a negative value and a NULL beside a value are saved too');

        $this->migration()->down();

        $rows = DB::table('users')->whereIn('id', [$max, $negative, $nullFlowers])->get()->keyBy('id');
        $this->assertSame('18446744073709551615', (string) $rows[$max]->flowers);
        $this->assertSame('9999999999999999.9999', (string) $rows[$max]->flowers_value);
        $this->assertSame('-1.5000', (string) $rows[$negative]->flowers_value);
        $this->assertNull($rows[$nullFlowers]->flowers);
        $this->assertSame('5.0000', (string) $rows[$nullFlowers]->flowers_value);
    }

    public function test_the_flowers_do_not_come_back_into_the_gifts_feature(): void
    {
        $root = base_path('Modules/Gifts');
        $hits = [];
        foreach ((new Finder)->files()->in($root)->notPath(['Migrations', 'Tests', 'deploy'])->notName(['CHANGELOG.md', 'signature.json', 'feature.json', 'migrations.inventory.json']) as $file) {
            if (preg_match('/flower/i', $file->getContents())) {
                $hits[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $hits, 'the flowers were removed by the owner (2026-11-14): no live file of the gifts feature may name them');
    }
}
