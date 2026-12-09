<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#100. Owner decision 2026-09-18:
 * agencies.agency_manger_id - the capability that hands an account the whole
 * agency's money through AuthorizesAgencyAccess::managesAgency() (wallet,
 * salaries, members' gift totals, ranking scores) - belongs to the agency's
 * OWNER and to no other account.
 *
 * #136 (b68ab8bf) made the column unwritable from any request. App\Traits\
 * AgencyManagerMirrorsOwner now makes every model save derive it from
 * app_owner_id. This migration does the two things code cannot: it aligns the
 * rows that already exist, and it makes the database itself refuse a row where
 * the two disagree, so a raw UPDATE, a console command or a future panel cannot
 * reopen the grant.
 *
 * Measured before writing this: agency_manger_id is NULL on every agency of
 * every client (28 agencies), so the backfill only writes the owner id onto
 * owned agencies and changes no one's access - app_owner_id already granted the
 * owner everything managesAgency() grants. What the mirror does change is the
 * panel-side lists keyed on it (AdminUsersController::agencies():229,
 * AdminUsersService:25 and :53, Admin::agencies()): an admin_users row whose
 * app_id is an agency owner now lists that owner's own agency there.
 *
 * Ownerless agencies (app_owner_id NULL, the vacant seat of the 2026-09-01
 * directive) get NULL, which is exactly "nobody holds this capability".
 * Soft-deleted rows are included: the agency is a permanent entity and its
 * deleted_at can be lifted again (2026_09_01_000000).
 *
 * What the CHECK forbids is precisely the grant: a non-NULL agency_manger_id
 * that is not the owner. NULL stays legal - it means nobody holds the
 * capability, which is what every agency on every client reads today and what
 * an ownerless agency must keep reading - so an INSERT that names an owner and
 * leaves the mirror out still works, and only the model guard has to remember
 * to fill it in. Equality is NULL-safe (`<=>`, which never returns NULL the way
 * `=` would and so cannot be silently satisfied).
 *
 * Adding a CHECK is a table rebuild rather than an online ALTER, which is why
 * the backfill runs first and why the bounded lock wait below exists: agencies
 * is a ~30-row table on every server, but waiting behind a long transaction
 * with the default lock_wait_timeout (a year) would queue every later query on
 * the table.
 * Servers whose engine predates CHECK support (MySQL < 8.0.16, MariaDB < 10.2)
 * keep the backfill and the model guard, and log that the DB guard was skipped.
 */
return new class extends Migration
{
    private const CONSTRAINT = 'chk_agencies_manager_is_owner';

    private const LOCK_WAIT_SECONDS = 10;

    public function up(): void
    {
        if (! $this->columnsExist()) {
            Log::warning('agency_manager_id_mirrors_the_agency_owner: agencies.app_owner_id/agency_manger_id missing, skipping.');

            return;
        }

        $realigned = DB::table('agencies')
            ->whereRaw('NOT (`agency_manger_id` <=> `app_owner_id`)')
            ->update(['agency_manger_id' => DB::raw('`app_owner_id`')]);

        Log::info('agency_manager_id_mirrors_the_agency_owner: realigned ' . $realigned . ' agencies onto their owner.');

        if (! $this->supportsCheckConstraints()) {
            Log::warning('agency_manager_id_mirrors_the_agency_owner: engine has no CHECK constraints, DB guard skipped.');

            return;
        }

        if ($this->constraintExists()) {
            return;
        }

        $this->withBoundedLockWait(function () {
            DB::statement('ALTER TABLE `agencies` ADD CONSTRAINT `' . self::CONSTRAINT
                . '` CHECK (`agency_manger_id` IS NULL OR `agency_manger_id` <=> `app_owner_id`)');
        });
    }

    /**
     * Only the constraint comes off. The backfill has no safe inverse: the
     * values it overwrote were the very grants #100 removed, and re-inventing
     * them would hand somebody's money back to whoever the column used to name.
     */
    public function down(): void
    {
        if (! $this->columnsExist() || ! $this->supportsCheckConstraints() || ! $this->constraintExists()) {
            return;
        }

        $this->withBoundedLockWait(function () {
            DB::statement('ALTER TABLE `agencies` DROP CONSTRAINT `' . self::CONSTRAINT . '`');
        });
    }

    private function columnsExist(): bool
    {
        return Schema::hasTable('agencies')
            && Schema::hasColumn('agencies', 'app_owner_id')
            && Schema::hasColumn('agencies', 'agency_manger_id');
    }

    private function supportsCheckConstraints(): bool
    {
        $version = (string) DB::selectOne('select version() as v')->v;

        if (stripos($version, 'mariadb') !== false) {
            return version_compare($this->numericVersion($version), '10.2.1', '>=');
        }

        return version_compare($this->numericVersion($version), '8.0.16', '>=');
    }

    private function numericVersion(string $version): string
    {
        preg_match('/^\d+\.\d+\.\d+/', $version, $m);

        return $m[0] ?? '0.0.0';
    }

    /**
     * Read from SHOW CREATE TABLE rather than information_schema: MySQL 8 lists
     * a CHECK in TABLE_CONSTRAINTS, MariaDB lists it in CHECK_CONSTRAINTS and
     * only in some point releases in the former. The DDL text is the one answer
     * both engines always give.
     */
    private function constraintExists(): bool
    {
        $ddl = (array) DB::selectOne('SHOW CREATE TABLE `agencies`');

        return str_contains(implode("\n", array_map('strval', $ddl)), self::CONSTRAINT);
    }

    private function withBoundedLockWait(callable $work): void
    {
        $previous = DB::selectOne('SELECT @@session.lock_wait_timeout AS t')->t;

        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            $work();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . (int) $previous);
        }
    }
};
