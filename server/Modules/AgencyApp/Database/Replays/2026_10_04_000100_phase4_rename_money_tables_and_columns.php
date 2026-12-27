<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The renamer lives HERE, not in app/ or in a second file: this migration must run with nothing but database/migrations
 * (--migrate-first ships only that folder; guard MigrationsDoNotDependOnApplicationCodeTest). Declared once per process
 * (tests require this file many times); tests require_once this file to get the class.
 */
if (!class_exists('Phase4NameRenamer', false)) {
    /**
     * Renames of tables and columns (phase 4). Never deletes data.
     *
     * - tables: RENAME TABLE (metadata only). Columns: ALTER ... ALGORITHM=INPLACE, LOCK=NONE, which errors instead of silently
     *   rebuilding a money table;
     * - ONE honest exception, MySQL 8 only (measured on 8.4.5 with a client schema): a table that carries a CHECK constraint
     *   (user_target_earnings and admin_users have json_valid(...)) refuses INPLACE and INSTANT for ANY column rename,
     *   RENAME COLUMN and CHANGE alike (error 1845). Those renames run as ALGORITHM=COPY, LOCK=SHARED (reads allowed, writes wait):
     *   a real table rebuild, seconds at client sizes (<= ~10^4 rows), refused above MAX_COPY_ROWS. So the deploy still
     *   needs the maintenance window the plan already asks for; it is not 'metadata only' on those tables;
     * - idempotent: a rename whose old name is gone (or whose new name already exists) is skipped, so a half-failed
     *   run converges when it is run again; if BOTH names exist the table/column is inconsistent and it throws;
     * - MariaDB < 10.5.2 has no RENAME COLUMN: the column is changed with its full definition read from
     *   information_schema (never typed by hand, so it cannot drift from the live schema). Elsewhere RENAME COLUMN.
     */
    class Phase4NameRenamer
    {
        /** a MySQL 8 table copy (see renameColumn) is allowed only up to this many rows */
        private const MAX_COPY_ROWS = 1000000;

        /** @param array<string,string> $map old => new */
        public static function renameTables(array $map): void
        {
            foreach ($map as $old => $new) {
                $hasOld = Schema::hasTable($old);
                $hasNew = Schema::hasTable($new);
                if ($hasOld && $hasNew) {
                    throw new RuntimeException("Phase 4: both [$old] and [$new] exist; refusing to guess which one holds the data.");
                }
                if ($hasOld) {
                    DB::statement("RENAME TABLE `$old` TO `$new`");
                }
            }
        }

        /** @param array<string,array<string,string>> $map table => [old column => new column] */
        public static function renameColumns(array $map): void
        {
            foreach ($map as $table => $columns) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                $pending = [];
                foreach ($columns as $old => $new) {
                    $hasOld = self::hasColumnExact($table, $old);
                    $hasNew = self::hasColumnExact($table, $new);
                    if ($hasOld && $hasNew) {
                        throw new RuntimeException("Phase 4: both [$table.$old] and [$table.$new] exist; refusing to guess which one holds the data.");
                    }
                    if ($hasOld) {
                        $pending[$old] = $new;
                    }
                }
                // ONE statement per table: if MySQL has to copy the table (see renameColumnsOfTable) it copies it once
                if ($pending) {
                    self::renameColumnsOfTable($table, $pending);
                }
            }
        }

        /** The exact inverse of renameTables, in reverse order. */
        public static function revertTables(array $map): void
        {
            self::renameTables(array_reverse(array_flip($map), true));
        }

        /** The exact inverse of renameColumns. Pass the same map; table keys are the NEW table names. */
        public static function revertColumns(array $map): void
        {
            $inverse = [];
            foreach (array_reverse($map, true) as $table => $columns) {
                $inverse[$table] = array_reverse(array_flip($columns), true);
            }
            self::renameColumns($inverse);
        }

        public static function dropRoutines(array $names): void
        {
            foreach ($names as $name) {
                DB::unprepared('DROP PROCEDURE IF EXISTS `' . str_replace('`', '', $name) . '`');
            }
        }

        public static function hasColumnExact(string $table, string $column): bool
        {
            // information_schema compares case-insensitively; the exact (case-sensitive) name matters for `dB`
            $rows = DB::select(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            );
            foreach ($rows as $r) {
                if (((array) $r)['COLUMN_NAME'] === $column) {
                    return true;
                }
            }

            return false;
        }

        /** RENAME COLUMN: MySQL 8.0+, MariaDB 10.5.2+. Older servers (the MariaDB 10.4 of the test machines) use CHANGE. */
        public static function supportsRenameColumn(?string $version = null): bool
        {
            $v = $version ?? (string) DB::selectOne('SELECT VERSION() AS v')->v;
            preg_match('/^(?:5\.5\.5-)?(\d+)\.(\d+)\.(\d+)/', $v, $m);
            if (!isset($m[1])) {
                return false;
            }
            $semver = "$m[1].$m[2].$m[3]";

            return stripos($v, 'mariadb') === false
                ? version_compare($semver, '8.0.0', '>=')
                : version_compare($semver, '10.5.2', '>=');
        }

        /**
         * The ALTER clauses that rename these columns of one table, in ONE statement body (no ALTER TABLE prefix):
         * RENAME COLUMN on MySQL 8 / MariaDB 10.5.2+, CHANGE with the live definition otherwise.
         *
         * @param array<string,string> $pairs old => new
         */
        public static function renameClauses(string $table, array $pairs, ?string $version = null): string
        {
            $clauses = [];
            foreach ($pairs as $old => $new) {
                $clauses[] = self::supportsRenameColumn($version)
                    ? "RENAME COLUMN `$old` TO `$new`"
                    : "CHANGE `$old` `$new` " . self::definition($table, $old);
            }

            return implode(', ', $clauses);
        }

        private static function renameColumnsOfTable(string $table, array $pairs): void
        {
            $clauses = self::renameClauses($table, $pairs);
            try {
                DB::statement("ALTER TABLE `$table` ALGORITHM=INPLACE, LOCK=NONE, $clauses");

                return;
            } catch (QueryException $e) {
                // MySQL 8 (measured on 8.4.5, a client schema): a table that carries a CHECK constraint (user_target_earnings and
                // admin_users have json_valid) refuses an in-place rename of ANY of its columns (error 1845). A rename that needs a
                // table copy is safe on a small table, never on a big one: bounded by row count, and done ONCE for all the
                // columns of the table.
                if ((int) ($e->errorInfo[1] ?? 0) !== 1845) {
                    throw $e;
                }
                $rows = (int) DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(10000) */ COUNT(*) AS c FROM `$table`")->c;
                if ($rows > self::MAX_COPY_ROWS) {
                    throw new RuntimeException("Phase 4: [$table] needs a table copy to rename " . implode(', ', array_keys($pairs)) . " ($rows rows, limit " . self::MAX_COPY_ROWS . '); rename it in a maintenance window by hand.', 0, $e);
                }
                \Log::warning("Phase 4: [$table] renames " . count($pairs) . " column(s) in ONE table COPY (MySQL refuses an in-place rename on a table with a CHECK constraint); $rows rows.");
                DB::statement("ALTER TABLE `$table` ALGORITHM=COPY, LOCK=SHARED, $clauses");
            }
        }
        private static function definition(string $table, string $column): string
        {
            $rows = DB::select(
                'SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            );
            $c = null;
            foreach ($rows as $r) {
                $r = (array) $r;
                if ($r['COLUMN_NAME'] === $column) {
                    $c = $r;
                }
            }
            if (!$c) {
                throw new RuntimeException("Phase 4: column [$table.$column] vanished while reading its definition.");
            }
            $extra = strtolower((string) $c['EXTRA']);
            if (str_contains($extra, 'generated') || str_contains($extra, 'virtual') || str_contains($extra, 'persistent')) {
                throw new RuntimeException("Phase 4: [$table.$column] is a generated column; it must not be renamed by this helper.");
            }

            $sql = $c['COLUMN_TYPE'];
            if ($c['CHARACTER_SET_NAME']) {
                $sql .= ' CHARACTER SET ' . $c['CHARACTER_SET_NAME'] . ' COLLATE ' . $c['COLLATION_NAME'];
            }
            $sql .= $c['IS_NULLABLE'] === 'YES' ? ' NULL' : ' NOT NULL';
            $default = $c['COLUMN_DEFAULT'];
            if ($default !== null && !($c['IS_NULLABLE'] === 'YES' && strtoupper((string) $default) === 'NULL')) {
                $sql .= ' DEFAULT ' . $default; // MariaDB already returns string defaults quoted and expressions raw
            } elseif ($default !== null) {
                $sql .= ' DEFAULT NULL';
            }
            if (str_contains($extra, 'auto_increment')) {
                $sql .= ' AUTO_INCREMENT';
            }
            if (str_contains($extra, 'on update')) {
                $sql .= ' ' . strtoupper(substr($c['EXTRA'], stripos($c['EXTRA'], 'on update')));
            }
            if ((string) $c['COLUMN_COMMENT'] !== '') {
                $sql .= ' COMMENT ' . DB::getPdo()->quote($c['COLUMN_COMMENT']);
            }

            return $sql;
        }
    }
}

/*
 * Phase 4, tier A: money names in the database. No data is read, written or deleted. Names come from map() below (a copy of database/phase4-name-map.php, which the codemod and the tests read; a test pins the two equal).
 *
 * Tables: RENAME TABLE (metadata only). Columns: one ALTER per table, ALGORITHM=INPLACE, LOCK=NONE. EXCEPTION (MySQL 8, measured):
 * a table carrying a CHECK constraint (user_target_earnings, admin_users) refuses INPLACE, so ITS columns are renamed by ONE
 * ALGORITHM=COPY, LOCK=SHARED statement per table (a real rebuild, seconds at client sizes, refused above 1,000,000 rows):
 * deploy in the maintenance window. See Phase4NameRenamer (declared above).
 *
 * Order: the stored routine _SP_calculate_users_salaries (dead code, retired by the owner) is dropped first, then tables, then columns
 * (the map keys columns by the NEW table name). It is NOT recreated. down() is the inverse and puts the old body back (OLD_PROCEDURE).
 * Index names keep their old text on purpose (MariaDB 10.4 has no RENAME INDEX).
 *
 * A session lock_wait_timeout bounds the wait for the metadata lock (the server default is a year): a long transaction on one
 * of these tables makes the migration fail after LOCK_WAIT_SECONDS, nothing is recorded, and every step is re-checked, so
 * running it again later continues.
 */
return new class extends Migration
{
    private const LOCK_WAIT_SECONDS = 10;

    /** database/user-salaries.sql as it was before phase 4 (deleted with its command): only down() uses it. */
    private const OLD_PROCEDURE = <<<'SQLBODY'
CREATE PROCEDURE _SP_calculate_users_salaries
(
    IN _month INT,
    IN _year INT,
    IN target_check BOOLEAN
)
BEGIN




    CREATE TEMPORARY TABLE _days_calculation(


                                                id bigint unsigned NOT NULL ,
                                                monthly_diamond_received bigint NOT NULL DEFAULT '0',
                                                hours varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                                                monthly_days smallint NOT NULL DEFAULT '0',
                                                agency_id int(10) unsigned DEFAULT 0,
                                                target BIGINT DEFAULT 0,
                                                target_days INT DEFAULT 0,
                                                target_hours INT DEFAULT 0,
                                                target_usd INT DEFAULT 0,
                                                user_usd DOUBLE(8,2) DEFAULT 0,
                                                target_share DOUBLE(8,2) DEFAULT 0,
                                                agency_share_usd DOUBLE(8,2) DEFAULT 0


    );


#insert_user_data

    INSERT INTO _days_calculation  (id, monthly_diamond_received, hours ,
                                    monthly_days , agency_id )

    SELECT  U.id , U.monthly_diamond_received , COALESCE(SUM(LT.hours), 0) AS total_hours ,
            U.monthly_days , U.agency_id

    FROM users U
             LEFT JOIN live_times LT
                       ON U.id=LT.uid
                           AND YEAR(LT.created_at) = _year
                           AND MONTH(LT.created_at) = _month

    WHERE U.salary_is_updated =1 AND U.type_user <> 0
    GROUP BY U.id , U.monthly_diamond_received , U.monthly_days , U.agency_id
    ;

#turn_salary_is_updated_to_zero

    UPDATE users U
        JOIN
        ( SELECT
              id

          FROM _days_calculation

        ) AS calc  ON U.id = calc.id

    SET
        U.salary_is_updated=0 ;



#calculate_targets

    UPDATE _days_calculation AS daily
        CROSS JOIN  (
            SELECT
                diamonds,
                days AS target_days,
                hours AS target_hours,
                agency_share as target_share,
                usd as target_usd
            FROM
                targets
        ) AS  T ON  T.diamonds <= daily.monthly_diamond_received
    SET
        daily.target =(
            SELECT MAX(T.diamonds)
            FROM targets T
            WHERE
                    T.diamonds <= daily.monthly_diamond_received
        ),

        daily.target_days = (
            SELECT T.days
            FROM targets T
            WHERE T.diamonds IN
                  (
                      SELECT MAX(T.diamonds)
                      FROM targets T
                      WHERE T.diamonds <= daily.monthly_diamond_received)
        ),

        daily.target_hours = (
            SELECT T.hours
            FROM targets T
            WHERE T.diamonds IN
                  (
                      SELECT MAX(T.diamonds)
                      FROM targets T
                      WHERE T.diamonds <= daily.monthly_diamond_received)),

        daily.target_usd = (
            SELECT T.usd
            FROM targets T
            WHERE T.diamonds IN
                  (
                      SELECT MAX(T.diamonds)
                      FROM targets T
                      WHERE T.diamonds <= daily.monthly_diamond_received)),


        daily.target_share = (
            SELECT T.agency_share
            FROM targets T
            WHERE T.diamonds IN
                  (
                      SELECT MAX(T.diamonds)
                      FROM targets T
                      WHERE T.diamonds <= daily.monthly_diamond_received))
    ;


#calculate_user_usd


    UPDATE _days_calculation AS t

    SET
        t.user_usd = t.target_usd * 0.5 + CASE
                                              WHEN hours >= target_hours THEN 0.2 * target_usd
                                              ELSE 0
            END + CASE
                      WHEN monthly_days >= target_days THEN 0.3 * target_usd
                      ELSE 0
                         END,


        t.user_usd = CASE
                         WHEN (t.user_usd < t.target_usd) AND (target_check = 1) THEN 0 else t.user_usd
            END,

        t.agency_share_usd = t.user_usd * (target_share / 100)

    ;





#update_users_salaries

    UPDATE user_sallaries us
        JOIN
        ( SELECT
              id,
              monthly_diamond_received,
              hours,
              monthly_days,
              agency_id,
              target,
              target_days,
              target_hours,
              user_usd,
              agency_share_usd

          FROM _days_calculation

        ) AS calc  ON us.user_id = calc.id AND us.user_agency_id = calc.agency_id

    SET
        us.hours= CONCAT(calc.hours, ' / ', calc.target_hours),
        us.days = CONCAT(calc.monthly_days, ' / ', calc.target_days),
        us.sallary= calc.user_usd,
        us.agency_sallary= calc.agency_share_usd,
        us.updated_at= CURRENT_TIMESTAMP(),
        us.diamond= CONCAT(calc.monthly_diamond_received, ' / ', calc.target)

    WHERE
            us.user_id = calc.id AND
            us.month=_month     AND           #----------------MONTH(NOW())
            us.year=_year AND
            us.user_agency_id = calc.agency_id
    ;





#insert_into_users_salaries

    INSERT INTO user_sallaries
    ( user_id , hours , days , sallary, agency_sallary, cut_amount, month, year ,
      is_paid, user_agency_id , created_at , updated_at, diamond , extras )

    SELECT D.id , CONCAT(D.hours, ' / ', D.target_hours),
           CONCAT(D.monthly_days, ' / ', D.target_days),
           D.user_usd , D.agency_share_usd, '0' AS 'cut_amount',  _month ,
           _year ,'0' AS 'is_paid' , D.agency_id , CURRENT_TIMESTAMP() AS 'created_at' ,
           CURRENT_TIMESTAMP() AS 'updated_at' , CONCAT(D.monthly_diamond_received, ' / ', D.target) ,
           NULL AS 'extras'

    FROM   _days_calculation D
    WHERE

            D.id NOT IN (SELECT user_id FROM user_sallaries S
                         where D.agency_id = S.user_agency_id AND S.month = _month AND S.year = _year )

    ;





    CREATE TEMPORARY TABLE _calculate_agency_salaries

    SELECT  U.user_agency_id ,sum(U.agency_sallary) AS 'agency_sallary'
    FROM user_sallaries U
    WHERE U.month= _month AND U.year= _year
    GROUP BY U.user_agency_id;


#update_agency_salaries

    UPDATE agency_sallaries S
        JOIN _calculate_agency_salaries temp ON S.agency_id  = temp.user_agency_id
    SET S.sallary = temp.agency_sallary,
        S.updated_at=CURRENT_TIMESTAMP()
    WHERE
            S.month=_month   AND           #----------------MONTH(NOW())
            S.year=_year
    ;


#insert_into_agency_salaries

    INSERT INTO agency_sallaries
    ( agency_id , sallary , cut_amount , month, year, is_paid, created_at, updated_at )

    SELECT temp.user_agency_id , temp.agency_sallary,'0' AS 'cut_amount', _month AS 'month' , _year AS 'year',
           '0' AS 'is_paid'   , CURRENT_TIMESTAMP() AS 'created_at' ,
           CURRENT_TIMESTAMP() AS 'updated_at'


    FROM  _calculate_agency_salaries temp
    WHERE

            temp.user_agency_id NOT IN (SELECT A.agency_id FROM agency_sallaries A
                                        where temp.user_agency_id = A.agency_id AND A.month = _month  AND A.year = _year )

    ;


DROP TABLE _days_calculation;
DROP TABLE _calculate_agency_salaries;




END;
SQLBODY;

    /** @return array{tables:array,columns:array,dropped_routines:array} */
    public function map(): array
    {
        return [
            // old table => new table
            'tables' => [
                'user_sallaries'             => 'user_target_earnings',
                'agency_sallaries'           => 'agency_target_earnings',
                'bd_salaries'                => 'bd_monthly_earnings',
                'bd_agency_host_sallaries'   => 'bd_agency_host_earnings',
                'room_salaries'              => 'room_target_earnings',
                'salary_trxs'                => 'earning_payout_transactions',
                'salary_month_closes'        => 'target_earning_month_closes',
                'salary_window_closes'       => 'target_earning_window_closes',
                'salary_unsettled_hosts'     => 'target_earning_unsettled_hosts',
                'salary_requests'            => 'earning_withdrawal_requests',
                'agent_salary_requests'      => 'agent_earning_withdrawal_requests',
                'pending_salary_requests'    => 'pending_earning_withdrawal_requests',
                'agency_transfer_salaries'   => 'agency_earning_transfers',
            ],

            // NEW table name => [old column => new column]
            'columns' => [
                'user_target_earnings'                => ['sallary' => 'earning_usd', 'agency_sallary' => 'agency_earning_usd', 'pending_dollar' => 'pending_earning_usd', 'dB' => 'bd_commission_usd', 'owner_pide' => 'owner_paid_usd'],
                'agency_target_earnings'              => ['sallary' => 'earning_usd'],
                'bd_monthly_earnings'                 => ['salary' => 'earning_usd'],
                // running total of the host's earnings under this BD (amount is the per-row delta and keeps its name)
                'bd_agency_host_earnings'             => ['salary' => 'cumulative_earning_usd'],
                'room_target_earnings'                => ['salary' => 'earning_usd'],
                'agency_earning_transfers'            => ['salary' => 'earning_usd'],
                'pending_earning_withdrawal_requests' => ['salary' => 'amount_usd'],
                'agent_earning_withdrawal_requests'   => ['salary_request_id' => 'withdrawal_request_id'],
                'unit_target_payouts'                 => ['user_sallary_id' => 'user_target_earning_id'],
                // salary_is_updated is a dirty bit raised by every received gift (GREATEST(..,1)) and cleared by the sweep
                'users'                               => ['salary_is_updated' => 'target_earning_needs_update', 'transfer_salary' => 'earnings_transfer_enabled'],
                'admin_users'                         => ['transfer_salary' => 'earnings_transfer_enabled'],
            ],

            // old short class name => new short class name (the file is renamed with it)
            'classes' => [
                'UserSallary'                    => 'UserTargetEarning',
                'AgencySallary'                  => 'AgencyTargetEarning',
                'BdSalary'                       => 'BdMonthlyEarning',
                'BdAgencyHostSallary'            => 'BdAgencyHostEarning',
                'RoomSalary'                     => 'RoomTargetEarning',
                'SalaryTrx'                      => 'EarningPayoutTransaction',
                'SalaryRequest'                  => 'EarningWithdrawalRequest',
                'AgentSalaryRequest'             => 'AgentEarningWithdrawalRequest',
                'PendingSalaryRequest'           => 'PendingEarningWithdrawalRequest',
                'AgencyTransferSalary'           => 'AgencyEarningTransfer',
                'SalaryCloseLedger'              => 'TargetEarningCloseLedger',
                'SalaryDistributionRatioMisconfigured' => 'TargetEarningDistributionRatioMisconfigured',
                'DiamondsConsumedDuringSalaryPass'     => 'DiamondsConsumedDuringEarningPass',
            ],

            // column tokens that mean ONE thing everywhere they appear as code (word-bounded). The codemod rewrites them
            // everywhere EXCEPT the manual dirs below. 'dB' is handled separately (quoted / ->dB only).
            'column_tokens' => [
                'agency_sallary'    => 'agency_earning_usd',
                'sallary'           => 'earning_usd',
                'pending_dollar'    => 'pending_earning_usd',
                'owner_pide'        => 'owner_paid_usd',
                'user_sallary_id'   => 'user_target_earning_id',
                'salary_is_updated' => 'target_earning_needs_update',
                'transfer_salary'   => 'earnings_transfer_enabled',
                'salary_request_id' => 'withdrawal_request_id',
            ],

            // Files where the same token is a JSON key the published APK reads (aliases, input fallbacks): column tokens are
            // NOT rewritten there; table/class renames still are. Batch C edits these by hand.
            'manual_column_paths' => [
                'app/Http/Resources/',
                'app/Http/Controllers/',
                'Modules/SalaryTransaction/Http/',
                'Modules/SalaryTransaction/Transformers/',
                'Modules/AgencyApp/',
                'Modules/UsersWallet/Helpers/WalletHelper.php',   // keeps `new ?? old` payload fallbacks
            ],

            // never rewritten (historical migrations are history; docs describe the old names on purpose)
            'exclude_paths' => [
                'vendor/', 'node_modules/', 'public/build/', 'storage/', 'docs/',
                'database/migrations/', 'Modules/*/Database/Migrations/',
                'database/phase4-name-map.php', 'scripts/phase4-codemod.php',
                'tests/Feature/Phase4/',
                // tests that run/assert a HISTORICAL migration on the legacy shape (tests/Concerns/RunsOnLegacyMoneyNames)
                'tests/Feature/MoneyStageMigrations/',
                'tests/Feature/Migrations/SalaryOpenRowAndWalletNameAreUniqueTest.php',
                'tests/Feature/Targets/RawDiamondReceivedBackfillMigrationTest.php',
                // API contract fixtures keep the old JSON keys on purpose (they are the aliases the APK reads)
                'tests/Fixtures/api-contract/',
            ],
            // ...except the phase-4 migrations themselves
            'include_paths' => [],

            // STORED VALUES the codemod must never rewrite: keys/values that live in the settings table, caches or queues of every
            // database. Each regex is masked before any replacement (the rest of the line is still rewritten) and restored after.
            // `transfer_salary` is BOTH a users/admin_users column (renamed) AND a stored settings key (never renamed).
            'protected_literals' => [
                '/settings\(\)->(?:get|set)\(\s*[\'"]transfer_salary[\'"]/',
                '/Common::(?:getConfig|setConfig)\(\s*[\'"]transfer_salary[\'"]/',
                '/[\'"]transfer_salary[\'"]\s*=>\s*[\'"][01][\'"]/',     // FeatureFlagsDefaultsSeeder: the default row of the settings key
            ],
            // settings keys that exist as rows in every database: a test fails if code stops using them or a new name appears
            'stored_settings_keys' => ['transfer_salary', 'transfer_salary_reliable_shipping_agency'],

            // THIRD class of trap: a token that is a mapped COLUMN on one model but an ACCESSOR on another.
            // `transfer_salary` is a boolean column on users/admin_users, but on Agency/ShippingAgency it is
            // SalaryTransferTrait::getTransferSalaryAttribute(): a dollar balance from agency_earning_transfers (the app's `salaryTransfer`).
            // token => path prefixes where it is NOT the column. The guard test checks the accessor still exists.
            'token_skip_paths' => [
                'transfer_salary' => ['Modules/AgencyApp/Transformers/Api/V1/AgencyResource.php', 'Modules/AgencyApp/', 'app/Http/Resources/Api/V1/Agency'],
            ],

            // a line carrying this marker is left alone (deliberate old-name fallback)
            'legacy_marker' => 'legacy-alias',

            // a stored procedure / routine that embeds old names: dropped by the migration, recreated lazily by code
            'dropped_routines' => ['_SP_calculate_users_salaries'],

            // Tier B (spelling). Applied by its own migration, only if tier A is green.
            'tier_b' => [
                'tables' => [
                    'agency_manger_app_dash'    => 'agency_manager_app_dash',
                    'agency_manger_deleteds'    => 'agency_manager_deleteds',
                    'agency_manger_pulling_out' => 'agency_manager_pulling_out',
                    'change_agency_mangers'     => 'change_agency_managers',
                    'percentage_agency_manger'  => 'percentage_agency_manager',
                ],
                'columns' => [
                    'agencies' => ['agency_manger_id' => 'agency_manager_id', 'agency_dash_manger_id' => 'agency_dash_manager_id'],
                ],
            ],

            // left alone on purpose (no model, no runtime code)
            'orphans' => ['request_take_salaries', 'owneragancybide'],
        ];
    }

    public function up(): void
    {
        $map = $this->map();

        $this->withBoundedLockWait(function () use ($map) {
            \Phase4NameRenamer::dropRoutines($map['dropped_routines']);
            \Phase4NameRenamer::renameTables($map['tables']);
            \Phase4NameRenamer::renameColumns($map['columns']);
        });
    }

    public function down(): void
    {
        $map = $this->map();

        $this->withBoundedLockWait(function () use ($map) {
            \Phase4NameRenamer::dropRoutines($map['dropped_routines']);
            \Phase4NameRenamer::revertColumns($map['columns']);
            \Phase4NameRenamer::revertTables($map['tables']);
            // the owner retired the procedure (dead code): up() only drops it; down() puts the OLD body back, on the old names
            DB::statement(self::OLD_PROCEDURE);
        });
    }

    private function withBoundedLockWait(callable $work): void
    {
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS v')->v;
        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            $work();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . $previous);
        }
    }
};
