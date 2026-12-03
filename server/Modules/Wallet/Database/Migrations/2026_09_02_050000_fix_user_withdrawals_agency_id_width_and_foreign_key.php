<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Repairs a promise 2026_08_31_240000_add_agency_id_to_user_withdrawals_table
 * never kept on databases where it had already run before this fix shipped.
 *
 * That migration's up() is guarded by
 * `if (Schema::hasColumn('user_withdrawals', 'agency_id')) return;` — correct
 * for re-runs, but it also means: if `agency_id` already existed on a given
 * database (found on meow_qa_c as `bigint(20) unsigned`, no foreign key —
 * added ahead of that migration while the agency-withdrawal feature was being
 * built), the migration recorded itself as done and silently skipped BOTH the
 * width fix and the `nullOnDelete` foreign key its own docblock promises.
 * Verified: a byte-for-byte fresh migrate produces the correct
 * `int(10) unsigned` + FK; the drift is state-dependent, not a defect in that
 * migration's code for a clean install.
 *
 * This migration brings any such database in line with what
 * 2026_08_31_240000 always intended, without assuming the data is clean:
 *
 *  - Narrows bigint -> int only if no existing value would overflow
 *    int unsigned (agencies.id's own width). A wider value would mean the
 *    column was written by something other than a real agencies.id and is
 *    left as-is with a warning — never silently truncated.
 *  - Adds the `nullOnDelete` foreign key only if every non-null value already
 *    resolves to a real agencies.id. MySQL would refuse the constraint
 *    outright (1452) if it did not, but an orphaned agency_id one row at a
 *    time is a data problem worth surfacing by name, not just a failed
 *    migration.
 *  - Everything here is skip-and-log, never destructive: on a database where
 *    either check fails, the column is left exactly as found and a warning
 *    names the offending row ids for manual reconciliation before this is
 *    re-attempted.
 *
 * Width note: agencies.id is `int unsigned` (increments), not bigint — this
 * mirrors the exact comment already in 2026_08_31_240000.
 */
return new class extends Migration
{
    private const TABLE = 'user_withdrawals';

    private const COLUMN = 'agency_id';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (!Schema::hasTable('agencies')) {
            Log::warning('fix_user_withdrawals_agency_id_width_and_foreign_key: agencies table missing, skipping.');

            return;
        }

        $this->narrowColumnIfSafe();
        $this->addForeignKeyIfSafe();
    }

    private function currentDataType(): string
    {
        return strtolower(DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [self::TABLE, self::COLUMN]
        )->DATA_TYPE);
    }

    /**
     * #208: was `collect(Schema::getForeignKeys(self::TABLE))->contains(...)`.
     * That compiles to a join across information_schema.key_column_usage and
     * information_schema.referential_constraints (Illuminate\Database\Schema\
     * Grammars\MySqlGrammar::compileForeignKeys) — on this MariaDB instance,
     * shared by many agents' test databases with thousands of tables between
     * them, that join hung indefinitely: reproduced directly, the identical
     * query still hadn't returned after an 8s max_statement_time and had to
     * be killed by the server. Every prior card worked around this by
     * skipping the file and hand-inserting the migrations row — sanctioned
     * once, but a real fix was owed (#208), not another skip.
     *
     * SHOW CREATE TABLE reads only this one table's own definition — no
     * cross-schema information_schema scan — and returns instantly
     * regardless of how many other tables exist on the server. It carries
     * every FOREIGN KEY constraint clause verbatim, so a column-name match
     * against it is equivalent to what getForeignKeys() would have reported.
     */
    private function hasForeignKey(): bool
    {
        $ddl = DB::selectOne('SHOW CREATE TABLE `' . self::TABLE . '`');
        $sql = $ddl->{'Create Table'} ?? '';

        return (bool) preg_match(
            '/CONSTRAINT `[^`]+` FOREIGN KEY \(`' . preg_quote(self::COLUMN, '/') . '`\)/i',
            $sql
        );
    }

    private function narrowColumnIfSafe(): void
    {
        if ($this->currentDataType() !== 'bigint') {
            return;
        }

        $max = DB::table(self::TABLE)->max(self::COLUMN);

        if ($max !== null && $max > 4294967295) {
            Log::warning(
                'fix_user_withdrawals_agency_id_width_and_foreign_key: '
                . 'agency_id holds a value wider than int unsigned, skipping narrow+FK.',
                ['max_value' => $max]
            );

            return;
        }

        DB::statement('ALTER TABLE `user_withdrawals` MODIFY `agency_id` INT UNSIGNED NULL');
    }

    private function addForeignKeyIfSafe(): void
    {
        if ($this->hasForeignKey()) {
            return;
        }

        if ($this->currentDataType() !== 'int') {
            // Narrowing above was skipped (oversized data) — a foreign key
            // against agencies.id (int unsigned) would fail with errno 150.
            return;
        }

        $orphans = DB::table(self::TABLE . ' as uw')
            ->leftJoin('agencies as a', 'a.id', '=', 'uw.' . self::COLUMN)
            ->whereNotNull('uw.' . self::COLUMN)
            ->whereNull('a.id')
            ->pluck('uw.id');

        if ($orphans->isNotEmpty()) {
            Log::warning(
                'fix_user_withdrawals_agency_id_width_and_foreign_key: '
                . 'orphaned agency_id values (no matching agencies.id), skipping FK. '
                . 'Resolve these user_withdrawals rows before re-running.',
                ['user_withdrawal_ids' => $orphans->all()]
            );

            return;
        }

        Schema::table(self::TABLE, function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->foreign(self::COLUMN)
                ->references('id')->on('agencies')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Intentionally a no-op. This migration only repairs drift left by
        // 2026_08_31_240000 on databases where it had already run — reverting
        // would recreate the exact gap it fixes (a wallet-carrying column with
        // no ON DELETE behaviour), and on a database where the original
        // migration already did its job correctly, this migration made no
        // change to undo in the first place.
        Log::info('fix_user_withdrawals_agency_id_width_and_foreign_key: down() is a no-op by design, see migration docblock.');
    }
};
