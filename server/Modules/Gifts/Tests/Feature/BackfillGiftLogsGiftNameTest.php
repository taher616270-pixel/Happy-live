<?php

namespace Modules\Gifts\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Carried-over gift_logs rows hold giftName NULL (the column was nullable until 2026_10_28_000100 tightened it). On a strict server that ALTER
 * failed with 1265 on the first such row; 2026_10_28_000099 gives them the empty name first.
 */
class BackfillGiftLogsGiftNameTest extends TestCase
{
    private const DIR = 'Modules/Gifts/Database/Migrations/';

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
        DB::statement('ALTER TABLE gift_logs MODIFY giftName VARCHAR(150) NULL');
        DB::table('gift_logs')->where('sender_id', 987651)->delete();
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftNum' => 1, 'giftPrice' => 1, 'sender_id' => 987651, 'receiver_id' => 987652, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftName' => 'Rose', 'giftNum' => 1, 'giftPrice' => 1, 'sender_id' => 987651, 'receiver_id' => 987653, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('gift_logs')->where('sender_id', 987651)->delete();
        DB::statement('ALTER TABLE gift_logs MODIFY giftName VARCHAR(150) NOT NULL');
        parent::tearDown();
    }

    private function run000100(): void
    {
        (require base_path(self::DIR . '2026_10_28_000100_optimize_the_gifts_varchar_lengths.php'))->up();
    }

    private function run000099(): void
    {
        (require base_path(self::DIR . '2026_10_28_000099_backfill_gift_logs_giftname.php'))->up();
    }

    public function test_the_broken_shape_the_tightening_alone_fails_on_a_null_row(): void
    {
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', 987651)->whereNull('giftName')->count(), 'the NULL row is built');

        try {
            $this->run000100();
            $this->fail('the NOT NULL tightening passed over a NULL row; the broken shape was not built');
        } catch (QueryException $e) {
            // MariaDB answers 1265 (data truncated), MySQL 8 answers 1138 (invalid use of NULL value): the same refusal
            $this->assertContains((int) ($e->errorInfo[1] ?? 0), [1265, 1138], 'the driver code of the refusal, not words in the message');
        }
    }

    public function test_the_backfill_then_the_tightening_succeeds(): void
    {
        $this->run000099();
        $this->run000100();

        $this->assertSame('NO', DB::selectOne('select is_nullable n from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', ['gift_logs', 'giftName'])->n);
        $this->assertSame(['' => 1, 'Rose' => 1], DB::table('gift_logs')->where('sender_id', 987651)->selectRaw('giftName, count(*) c')->groupBy('giftName')->pluck('c', 'giftName')->all());
    }

    public function test_a_row_that_has_a_name_keeps_it_and_a_second_run_changes_nothing(): void
    {
        $this->run000099();
        $this->run000099();

        $this->assertSame('Rose', DB::table('gift_logs')->where('receiver_id', 987653)->value('giftName'));
        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', 987651)->whereNull('giftName')->count());
    }

    public function test_the_backfill_goes_by_id_ranges_not_in_one_statement_over_the_table(): void
    {
        $far = (int) DB::table('gift_logs')->max('id') + 12000;
        DB::table('gift_logs')->insert([
            'id' => $far, 'giftId' => 1, 'giftNum' => 1, 'giftPrice' => 1, 'sender_id' => 987651, 'receiver_id' => 987654, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $updates = [];
        DB::listen(function ($q) use (&$updates) {
            if (stripos($q->sql, 'update `gift_logs`') === 0) {
                $updates[] = $q->sql;
            }
        });

        $this->run000099();

        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', 987651)->whereNull('giftName')->count(), 'the row three chunks away is filled too');
        $this->assertGreaterThanOrEqual(3, count($updates), 'one statement per id range');
        foreach ($updates as $sql) {
            $this->assertStringContainsString('between', strtolower($sql), 'every statement is bounded by an id range');
        }
    }
}
