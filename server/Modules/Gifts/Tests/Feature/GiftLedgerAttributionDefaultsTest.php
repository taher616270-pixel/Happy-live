<?php

namespace Modules\Gifts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** a place that asks for no attribution (a moment, a reel) writes a row without receiver_obtain: the table must hand it 0 */
class GiftLedgerAttributionDefaultsTest extends TestCase
{
    private function defaultOf(string $column): mixed
    {
        return DB::selectOne('select column_default d from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', ['gift_logs', $column])->d;
    }

    public function test_the_migration_gives_a_not_null_column_without_a_default_the_default_zero(): void
    {
        $type = DB::selectOne('select column_type t from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', ['gift_logs', 'receiver_obtain'])->t;
        try {
            DB::statement('ALTER TABLE gift_logs ALTER COLUMN receiver_obtain DROP DEFAULT');
            $this->assertNull($this->defaultOf('receiver_obtain'), 'the broken shape is built');

            (require base_path('Modules/Gifts/Database/Migrations/2026_11_07_130000_give_the_ledger_attribution_columns_a_default.php'))->up();

            $this->assertSame(0.0, (float) $this->defaultOf('receiver_obtain'));
        } finally {
            DB::statement('ALTER TABLE gift_logs MODIFY receiver_obtain ' . $type . ' NOT NULL DEFAULT 0');
        }
    }

    public function test_a_row_without_attribution_columns_is_accepted(): void
    {
        DB::statement('ALTER TABLE gift_logs ALTER COLUMN receiver_obtain DROP DEFAULT');
        try {
            (require base_path('Modules/Gifts/Database/Migrations/2026_11_07_130000_give_the_ledger_attribution_columns_a_default.php'))->up();
            DB::table('gift_logs')->insert(['giftId' => 1, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 1, 'sender_id' => 1, 'receiver_id' => 2, 'created_at' => now(), 'updated_at' => now()]);
            $this->assertSame(1, DB::table('gift_logs')->where('sender_id', 1)->where('receiver_id', 2)->where('receiver_obtain', 0)->delete());
        } finally {
            DB::statement('ALTER TABLE gift_logs ALTER COLUMN receiver_obtain SET DEFAULT 0');
        }
    }
}
