<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The two per-language reason columns of charges and charge_invoices become one `admin_note` (Arabic first, English when the Arabic is empty).
 * The test puts the old shape back on the test database, runs the real migrations, and checks the data moved; the migration restores the new shape itself.
 */
class AdminNoteMigrationTest extends TestCase
{
    /** @dataProvider tables */
    public function test_old_reasons_are_merged_into_one_note_and_the_old_columns_go(string $table, string $path): void
    {
        if (! Schema::hasTable($table)) {
            $this->markTestSkipped("`{$table}` missing in the test DB.");
        }
        $migration = require base_path($path);
        $ids = [];

        try {
            if (Schema::hasColumn($table, 'admin_note')) {
                Schema::table($table, fn ($t) => $t->dropColumn('admin_note'));
            }
            foreach (['reason_en', 'reason_ar'] as $c) {
                if (! Schema::hasColumn($table, $c)) {
                    Schema::table($table, fn ($t) => $t->longText($c)->nullable());
                }
            }
            $base = $table === 'charges'
                ? ['charger_id' => 1, 'charger_type' => 'dash', 'user_id' => 1, 'user_type' => 'user', 'amount' => 1, 'usd' => 0, 'balance_before' => 0]
                : ['charge_id' => 1, 'user_id' => 1, 'type' => 'user'];
            $rows = [['reason_ar' => 'عربي', 'reason_en' => 'english'], ['reason_ar' => '', 'reason_en' => 'only english'], ['reason_ar' => null, 'reason_en' => null]];
            foreach ($rows as $r) {
                $ids[] = DB::table($table)->insertGetId($base + $r + ['created_at' => now(), 'updated_at' => now()]);
            }

            $migration->up();
            $migration->up(); // a second run does nothing

            $this->assertFalse(Schema::hasColumn($table, 'reason_en'));
            $this->assertFalse(Schema::hasColumn($table, 'reason_ar'));
            $this->assertSame(['عربي', 'only english', null], array_map(fn ($id) => DB::table($table)->where('id', $id)->value('admin_note'), $ids));
        } finally {
            if (! Schema::hasColumn($table, 'admin_note')) {
                $migration->up();
            }
            if ($ids !== []) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
        }
    }

    public static function tables(): array
    {
        return [
            'charges' => ['charges', 'Modules/Wallet/Database/Migrations/2026_11_15_100000_charges_carry_one_admin_note.php'],
            'charge_invoices' => ['charge_invoices', 'Modules/PaymentGateways/Database/Migrations/2026_11_15_100000_charge_invoices_carry_one_admin_note.php'],
        ];
    }
}
