<?php

namespace Modules\AgencyApp\Tests\Feature\Phase4;

use Phase4NameRenamer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
require_once __DIR__ . '/../../../Database/Replays/2026_10_04_000100_phase4_rename_money_tables_and_columns.php';

/**
 * Phase 4: the migrated database has the new money names and none of the old ones (Modules/AgencyApp/Tests/Support/phase4-name-map.php),
 * and nothing stored in it (procedure, trigger, view, CHECK) still talks about the old names.
 */
class SchemaNamesTest extends TestCase
{
    private array $map;

    /**
     * Tables and columns the rename gave a name that were retired afterwards, so neither name is there any more: the salary withdrawal add-on's
     * (wiped with it, 11-13), the agency earning transfers (retired), and the owner's paid column (dropped as dead, 10-21). The test asks that
     * both names are gone, not that the new one exists.
     */
    private const RETIRED_TABLES = ['salary_requests' => 'earning_withdrawal_requests', 'pending_salary_requests' => 'pending_earning_withdrawal_requests', 'agency_transfer_salaries' => 'agency_earning_transfers'];

    private const RETIRED_COLUMNS = ['user_target_earnings' => ['owner_pide' => 'owner_paid_usd'], 'agency_earning_transfers' => ['salary' => 'earning_usd'], 'pending_earning_withdrawal_requests' => ['salary' => 'amount_usd']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->map = require base_path('Modules/AgencyApp/Tests/Support/phase4-name-map.php');
    }

    public function test_every_old_table_is_gone_and_every_new_table_exists(): void
    {
        foreach ($this->map['tables'] as $old => $new) {
            $this->assertFalse(Schema::hasTable($old), "old table $old still exists");
            if ((self::RETIRED_TABLES[$old] ?? null) === $new) {
                $this->assertFalse(Schema::hasTable($new), "retired table $new is back");

                continue;
            }
            $this->assertTrue(Schema::hasTable($new), "new table $new is missing");
        }
    }

    public function test_every_old_column_is_gone_and_every_new_column_exists(): void
    {
        foreach ($this->map['columns'] as $table => $cols) {
            foreach ($cols as $old => $new) {
                $this->assertFalse(Phase4NameRenamer::hasColumnExact($table, $old), "$table.$old still exists");
                if ((self::RETIRED_COLUMNS[$table][$old] ?? null) === $new) {
                    $this->assertFalse(Phase4NameRenamer::hasColumnExact($table, $new), "retired column $table.$new is back");

                    continue;
                }
                $this->assertTrue(Phase4NameRenamer::hasColumnExact($table, $new), "$table.$new is missing");
            }
        }
    }

    public function test_the_generated_column_and_its_unique_index_survived(): void
    {
        $this->assertTrue(Phase4NameRenamer::hasColumnExact('user_target_earnings', 'open_key'));
        $extra = DB::selectOne("SELECT EXTRA AS e FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_target_earnings' AND COLUMN_NAME = 'open_key'")->e;
        $this->assertStringContainsString('GENERATED', strtoupper($extra));
        $this->assertNotEmpty(DB::select("SHOW INDEX FROM user_target_earnings WHERE Column_name = 'open_key'"));
    }

    public function test_money_columns_kept_their_decimal_type(): void
    {
        foreach (['user_target_earnings' => ['earning_usd', 'agency_earning_usd', 'pending_earning_usd'], 'agency_target_earnings' => ['earning_usd'], 'bd_monthly_earnings' => ['earning_usd']] as $t => $cols) {
            foreach ($cols as $c) {
                $type = DB::selectOne('SELECT DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$t, $c])->d;
                $this->assertSame('decimal', $type, "$t.$c must stay decimal");
            }
        }
    }

    /** The owner retired the dead procedure: the migration only drops it, and no code recreates it. */
    public function test_the_dead_earnings_procedure_is_gone_and_nothing_can_recreate_it(): void
    {
        foreach ($this->map['dropped_routines'] as $proc) {
            $this->assertNull(
                DB::selectOne('SELECT ROUTINE_NAME AS n FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = ?', [$proc]),
                "$proc must not exist after the phase-4 migration"
            );
        }
        $this->assertFileDoesNotExist(database_path('user-salaries.sql'));
        $this->assertFileDoesNotExist(app_path('Console/Commands/CalculateUserSalaries.php'));
        $this->assertFalse(method_exists(\Modules\AgencyApp\Traits\Earnings\UserEarningsTrait::class, 'updateUserSalary'), 'the trait method that created and called the procedure is back');
        $this->assertFalse(method_exists(\Modules\AgencyApp\Traits\Earnings\UserEarningsTrait::class, 'callProcedure'));
        $this->assertArrayNotHasKey('users:calculate-salaries', \Illuminate\Support\Facades\Artisan::all());
    }
    public function test_no_trigger_view_or_check_names_an_old_money_name(): void
    {
        $re = '(^|[^a-z0-9_])(' . implode('|', array_merge(array_keys($this->map['tables']), array_keys($this->map['column_tokens']))) . ')([^a-z0-9_]|$)';
        $this->assertSame([], DB::select('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND ACTION_STATEMENT REGEXP ?', [$re]));
        $this->assertSame([], DB::select('SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND VIEW_DEFINITION REGEXP ?', [$re]));
        $this->assertSame([], DB::select('SELECT CONSTRAINT_NAME FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CHECK_CLAUSE REGEXP ?', [$re]));
    }
}
