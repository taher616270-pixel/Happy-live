<?php

namespace Modules\AgencyApp\Tests\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 renames the earnings tables, columns and models (user_sallaries -> user_target_earnings, sallary -> earning_usd, ...). // legacy-alias
 * The money pins of tests/Feature/Phase4Money are written ONCE, with the OLD names, and run unchanged on both sides of the rename:
 * every name that the rename touches goes through this class, which answers with whatever the schema in front of it has.
 * A test that spells a table or a column by hand cannot be run on both sides, so it cannot prove "same numbers before and after".
 *
 * The map is a copy of the tables/columns/models of scratchpad/phase4-plan.md (Appendix A) that the Phase4Money tests use,
 * not a require of database/phase4-name-map.php: the pins must not depend on the file that drives the rename.
 */
final class EarningNames
{
    private const TABLES = [
        'user_sallaries'           => 'user_target_earnings', // legacy-alias
        'agency_sallaries'         => 'agency_target_earnings', // legacy-alias
        'bd_salaries'              => 'bd_monthly_earnings', // legacy-alias
        'bd_agency_host_sallaries' => 'bd_agency_host_earnings', // legacy-alias
        'room_salaries'            => 'room_target_earnings', // legacy-alias
        'salary_trxs'              => 'earning_payout_transactions', // legacy-alias
        'salary_requests'          => 'earning_withdrawal_requests', // legacy-alias
        'agency_transfer_salaries' => 'agency_earning_transfers', // legacy-alias
    ];

    /** old table => [old column => new column] */
    private const COLUMNS = [
        'user_sallaries'           => ['sallary' => 'earning_usd', 'agency_sallary' => 'agency_earning_usd', 'pending_dollar' => 'pending_earning_usd', 'dB' => 'bd_commission_usd'], // legacy-alias
        'agency_sallaries'         => ['sallary' => 'earning_usd'], // legacy-alias
        'bd_salaries'              => ['salary' => 'earning_usd'], // legacy-alias
        'bd_agency_host_sallaries' => ['salary' => 'cumulative_earning_usd'], // legacy-alias
        'room_salaries'            => ['salary' => 'earning_usd'], // legacy-alias
        'agency_transfer_salaries' => ['salary' => 'earning_usd'], // legacy-alias
        'users'                    => ['salary_is_updated' => 'target_earning_needs_update', 'transfer_salary' => 'earnings_transfer_enabled'], // legacy-alias
        'admin_users'              => ['transfer_salary' => 'earnings_transfer_enabled'], // legacy-alias
    ];

    private const MODELS = [
        'App\Models\UserSallary'      => 'Modules\AgencyApp\Entities\UserTargetEarning', // legacy-alias
        'App\Models\AgencySallary'    => 'Modules\AgencyApp\Entities\AgencyTargetEarning', // legacy-alias
        'App\Models\BdSalary'         => 'Modules\Bd\Entities\BdMonthlyEarning', // legacy-alias
        'App\Models\BdAgencyHostSallary' => 'Modules\Bd\Entities\BdAgencyHostEarning', // legacy-alias
        'App\Models\SalaryTrx'        => 'Modules\AgencyApp\Entities\EarningPayoutTransaction', // legacy-alias
    ];

    /** @var array<string, string> */
    private static array $tableCache = [];

    /** The table as this schema calls it. $old is always the pre-rename name. */
    public static function table(string $old): string
    {
        return self::$tableCache[$old] ??= (Schema::hasTable($old) ? $old : (self::TABLES[$old] ?? $old));
    }

    /** The column as this schema calls it. $oldTable and $oldColumn are the pre-rename names. */
    public static function col(string $oldTable, string $oldColumn): string
    {
        $new = self::COLUMNS[$oldTable][$oldColumn] ?? null;
        // by the exact name: MySQL answers hasColumn without case, and user_target_earnings keeps a dead `db` column, so the old `dB` was
        // taken as there and read as a property PHP does not have (case-sensitive): Undefined property $dB
        $columns = Schema::getColumnListing(self::table($oldTable));

        if ($new !== null && ! in_array($oldColumn, $columns, true) && in_array($new, $columns, true)) {
            return $new;
        }

        return $oldColumn;
    }

    /** Whatever the model class is called in this tree. */
    public static function model(string $oldClass): string
    {
        return class_exists($oldClass) ? $oldClass : (self::MODELS[$oldClass] ?? $oldClass);
    }

    /** Read one earnings value off a row object (stdClass from DB::table) by its OLD column name. */
    public static function get(object $row, string $oldTable, string $oldColumn)
    {
        return $row->{self::col($oldTable, $oldColumn)};
    }

    /** Row attributes keyed by NEW-or-OLD names for DB::table()->insert()/update(), given old-name keys. */
    public static function row(string $oldTable, array $oldKeyed): array
    {
        $out = [];
        foreach ($oldKeyed as $column => $value) {
            $out[self::col($oldTable, $column)] = $value;
        }

        return $out;
    }
}
