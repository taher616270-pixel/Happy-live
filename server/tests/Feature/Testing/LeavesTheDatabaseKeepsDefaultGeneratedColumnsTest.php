<?php

declare(strict_types=1);

namespace Tests\Feature\Testing;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\TestCase;

/**
 * MySQL 8 reports EXTRA = DEFAULT_GENERATED for every column with DEFAULT CURRENT_TIMESTAMP. The restore of LeavesTheDatabaseAsItFoundIt skipped it as if it
 * were a generated column, so the restored row got a NEW created_at, the checksum moved, and the class ended with «left these tables different». Only a
 * VIRTUAL / STORED generated column cannot be inserted into and is skipped.
 */
final class LeavesTheDatabaseKeepsDefaultGeneratedColumnsTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    private const TABLE = 'zz_leaves_default_generated';

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('DROP TABLE IF EXISTS `' . self::TABLE . '`');
        DB::statement('CREATE TABLE `' . self::TABLE . '` (id INT PRIMARY KEY, a INT NOT NULL, g INT AS (a + 1) VIRTUAL, s INT AS (a + 2) STORED, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        DB::statement('INSERT INTO `' . self::TABLE . '` (id, a, created_at) VALUES (1, 10, \'2020-01-01 00:00:00\')');
    }

    protected function tearDown(): void
    {
        DB::statement('DROP TABLE IF EXISTS `' . self::TABLE . '`');
        parent::tearDown();
    }

    public function test_a_column_with_default_current_timestamp_is_restored_with_its_value_and_a_real_generated_column_is_skipped(): void
    {
        $this->rememberTheDatabase();
        DB::statement('INSERT INTO `' . self::TABLE . '` (id, a) VALUES (2, 20)');
        DB::statement('UPDATE `' . self::TABLE . '` SET a = 11 WHERE id = 1');

        $differing = self::putTheDatabaseBack();

        $this->assertSame([], $differing, 'the table is put back with the same checksum');
        $rows = DB::table(self::TABLE)->orderBy('id')->get();
        $this->assertCount(1, $rows);
        $this->assertSame('2020-01-01 00:00:00', $rows[0]->created_at, 'created_at is the remembered one, not a new CURRENT_TIMESTAMP');
        $this->assertSame(10, (int) $rows[0]->a);
        $this->assertSame(11, (int) $rows[0]->g, 'the virtual column is computed again, not inserted');
        $this->assertSame(12, (int) $rows[0]->s);
    }
}
