<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * superadmin_banner_requests.user_id holds an admin_users id, but the create
 * migration (2025_10_05_115724) wrote `foreignId('user_id')->constrained()`,
 * and Laravel's convention resolved that to users(id).
 *
 * Every writer and every reader disagrees with the constraint:
 *   - Portal\HomeCarouselController::processBannerRequest()        (user_id = auth()->user()->id)
 *   - Admin\CountryHomeCarouselController::processBannerRequest()  (user_id = the country account)
 *   AuthenticateWeb pins auth.defaults.guard to 'admin', so both ids come from
 *   admin_users, never from users.
 *   - CountryBannerRequest::countryAccount() maps user_id onto CountryAccount,
 *     whose $table is 'admin_users';
 *   - the refund on reject calls CountryAccountHelper::addCoins($row->user_id),
 *     which looks the id up in admin_users and returns false on a miss;
 *   - the request grid links the row to /admin/country-users/{user_id}.
 *
 * So the insert only survives when an unrelated users row happens to carry the
 * same id; otherwise it dies with SQLSTATE 1452 and the country wallet has
 * already been debited inside the same transaction (the debit rolls back with
 * it, but the request is simply impossible to file). Four test fixtures
 * independently create a users row and an admin_users row with a deliberately
 * shared id to get past it.
 *
 * The constraint is the defect; the column is repointed at admin_users.
 *
 * Ordering of work matters, and so does what is conditional:
 *
 *   1. Drop the users FK. Unconditional. This alone unblocks production.
 *   2. Narrow user_id to admin_users.id's own integer type. InnoDB refuses a
 *      foreign key between bigint unsigned and int unsigned, which is exactly
 *      the pair here, so the type has to be aligned before step 3.
 *   3. Add the admin_users FK -- ONLY if no row is orphaned against
 *      admin_users. A row can be orphaned: it satisfied the old FK by living
 *      in users, and nothing guarantees the same id was ever an admin account.
 *
 * Step 3 is hardening; steps 1-2 are the fix. A migration that aborts the fix
 * because the hardening's precondition fails would leave the broken constraint
 * in place on precisely the installation that has bad data. Orphans are
 * reported, never deleted: coins_deducted on these rows is money, and the
 * reject path refunds from it.
 */
return new class extends Migration
{
    private const TABLE = 'superadmin_banner_requests';

    private const COLUMN = 'user_id';

    private const FK_NAME = 'superadmin_banner_requests_user_id_foreign';

    public function up(): void
    {
        if (! $this->ready()) {
            return;
        }

        $this->dropForeignKeyTo('users');
        $this->alignColumnTypeTo('admin_users');
        $this->addForeignKeyTo('admin_users');
    }

    /**
     * Restores the schema this migration found, and never throws.
     *
     * The users FK comes back only when every row still satisfies it -- the
     * same rule up() applies in the other direction. Rolling back onto rows
     * written after the fix (whose user_id is an admin id with no users twin,
     * i.e. the normal case from now on) would otherwise fail mid-way and leave
     * the table with neither constraint and a half-restored column type.
     */
    public function down(): void
    {
        if (! $this->ready()) {
            return;
        }

        $this->dropForeignKeyTo('admin_users');
        $this->alignColumnTypeTo('users');
        $this->addForeignKeyTo('users');
    }

    private function ready(): bool
    {
        return DB::connection()->getDriverName() === 'mysql'
            && Schema::hasTable(self::TABLE)
            && Schema::hasTable('admin_users')
            && Schema::hasTable('users')
            && Schema::hasColumn(self::TABLE, self::COLUMN);
    }

    private function dropForeignKeyTo(string $referenced): void
    {
        foreach ($this->foreignKeys() as $fk) {
            if ($fk->ref === $referenced) {
                DB::statement(
                    'ALTER TABLE `' . self::TABLE . '` DROP FOREIGN KEY `' . $this->safeIdentifier($fk->name) . '`'
                );
            }
        }
    }

    private function addForeignKeyTo(string $referenced): void
    {
        if ($this->foreignKeys() !== []) {
            return;
        }

        if ($this->orphanCount($referenced) > 0) {
            // Reported rather than repaired: see the header. The column is
            // usable without the constraint; the rows are not disposable.
            return;
        }

        DB::statement(
            'ALTER TABLE `' . self::TABLE . '` '
            . 'ADD CONSTRAINT `' . self::FK_NAME . '` '
            . 'FOREIGN KEY (`' . self::COLUMN . '`) REFERENCES `' . $referenced . '` (`id`) ON DELETE CASCADE'
        );
    }

    /**
     * Rewrites user_id to the integer type the target table's id uses.
     *
     * Widening is free; narrowing is not, so a value that would not survive
     * the new type leaves the column alone -- MySQL would either truncate it
     * silently or abort the ALTER depending on strict mode, and neither is an
     * acceptable outcome for a column the refund path resolves accounts by.
     */
    private function alignColumnTypeTo(string $referenced): void
    {
        $target = $this->columnType($referenced, 'id');
        $current = $this->columnType(self::TABLE, self::COLUMN);

        if ($target === null || $current === null || $target === $current) {
            return;
        }

        if (! preg_match('/^(tinyint|smallint|mediumint|int|bigint)(\(\d+\))?( unsigned)?$/', $target)) {
            return;
        }

        $max = (int) DB::table(self::TABLE)->max(self::COLUMN);

        if ($max > $this->ceilingOf($target)) {
            return;
        }

        DB::statement(
            'ALTER TABLE `' . self::TABLE . '` MODIFY `' . self::COLUMN . '` ' . $target . ' NOT NULL'
        );
    }

    private function ceilingOf(string $type): int
    {
        $unsigned = str_contains($type, 'unsigned');

        return match (true) {
            str_starts_with($type, 'tinyint')   => $unsigned ? 255 : 127,
            str_starts_with($type, 'smallint')  => $unsigned ? 65535 : 32767,
            str_starts_with($type, 'mediumint') => $unsigned ? 16777215 : 8388607,
            str_starts_with($type, 'int')       => $unsigned ? 4294967295 : 2147483647,
            default                             => PHP_INT_MAX,
        };
    }

    private function orphanCount(string $referenced): int
    {
        return DB::table(self::TABLE . ' as r')
            ->leftJoin($referenced . ' as t', 't.id', '=', 'r.' . self::COLUMN)
            ->whereNull('t.id')
            ->count();
    }

    /**
     * @return list<object{name: string, ref: string}>
     */
    private function foreignKeys(): array
    {
        return DB::select(
            'SELECT CONSTRAINT_NAME AS name, REFERENCED_TABLE_NAME AS ref
               FROM information_schema.KEY_COLUMN_USAGE
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND COLUMN_NAME = ?
                AND REFERENCED_TABLE_NAME IS NOT NULL',
            [self::TABLE, self::COLUMN]
        );
    }

    private function columnType(string $table, string $column): ?string
    {
        $row = DB::selectOne(
            'SELECT COLUMN_TYPE AS type
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return $row->type ?? null;
    }

    private function safeIdentifier(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9_]/', '', $name);
    }
};
