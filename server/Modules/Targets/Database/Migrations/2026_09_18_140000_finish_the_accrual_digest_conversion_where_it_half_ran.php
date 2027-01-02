<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Converges unit_target_accruals on any database that took the FIRST version of
 * 2026_09_18_130000.
 *
 * That version put the digest's unique index under the old key's name and could
 * strand the table with no unique index at all; it has been rewritten. A
 * database that already recorded it will never run it again, so the correction
 * needs a migration of its own - a rewritten migration is not a migration that
 * runs.
 *
 * Three states are possible and all three end here in the same place:
 *   - never ran it (fresh install): 2026_09_18_110000 already created the final
 *     shape, so this finds nothing to do;
 *   - ran the rewritten one: the same, nothing to do;
 *   - ran the first one: the digest column is there under the wrong index name,
 *     and the name is corrected here - the new index is added BEFORE the old
 *     one is dropped, so the table is never without a unique on the digest.
 */
return new class extends Migration
{
    private const TABLE = 'unit_target_accruals';

    private const OLD_INDEX = 'uq_unit_target_accruals_key';

    private const NEW_INDEX = 'uq_unit_target_accruals_digest';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'accrual_digest')) {
            return;
        }

        if ($this->indexExists(self::NEW_INDEX) && ! $this->indexExists(self::OLD_INDEX) && ! $this->digestIsNullable()) {
            return;
        }

        if (! $this->indexExists(self::NEW_INDEX)) {
            // ADDED FIRST. Between these two statements the table carries two
            // uniques over the same column, which is redundant and safe; the
            // other order leaves a window with none, which is what this whole
            // correction is about.
            DB::statement('ALTER TABLE `' . self::TABLE . '` ADD UNIQUE INDEX `' . self::NEW_INDEX . '` (`accrual_digest`)');
        }

        if ($this->indexExists(self::OLD_INDEX)) {
            DB::statement('ALTER TABLE `' . self::TABLE . '` DROP INDEX `' . self::OLD_INDEX . '`');
        }

        if (! $this->indexExists('idx_unit_target_accruals_created')) {
            DB::statement('ALTER TABLE `' . self::TABLE . '` ADD INDEX `idx_unit_target_accruals_created` (`created_at`)');
        }

        // AND THE COLUMN HAS TO END UP NOT NULL. A unique index tolerates
        // repeated NULLs, so a converged-but-nullable digest is a dedup check
        // that silently passes for every row that has no digest - the first
        // version of 130000 could leave exactly that, and adding the index
        // without this would have left it for ever.
        if ($this->digestIsNullable()) {
            $orphans = DB::table(self::TABLE)->whereNull('accrual_digest')->count();

            if ($orphans > 0) {
                // They cannot be digested from anything: accrual_key is the only
                // source and by this point it is gone. Each one is an
                // exactly-once receipt, so they are named, not deleted.
                throw new RuntimeException(sprintf(
                    'unit_target_accruals has %d row(s) with a NULL accrual_digest and no key to rebuild it '
                    . 'from, so the column cannot be made NOT NULL. They must be resolved by hand: each is a '
                    . 'receipt, and deleting one lets a redelivered gift be counted twice. First ids: %s',
                    $orphans,
                    implode(',', DB::table(self::TABLE)->whereNull('accrual_digest')->orderBy('id')->limit(20)->pluck('id')->all())
                ));
            }

            DB::statement('ALTER TABLE `' . self::TABLE . '` MODIFY `accrual_digest` BINARY(16) NOT NULL');
        }
    }

    private function digestIsNullable(): bool
    {
        return DB::table('information_schema.columns')
            ->selectRaw('IS_NULLABLE AS is_nullable')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', self::TABLE)
            ->where('column_name', 'accrual_digest')
            ->value('is_nullable') === 'YES';
    }

    public function down(): void
    {
        // Nothing: the index this adds is the one 2026_09_18_130000 owns, and
        // rolling it back would leave the table unguarded.
    }

    private function indexExists(string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', self::TABLE)
            ->where('index_name', $index)
            ->exists();
    }
};
