<?php

namespace Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Shared base for the regression guards.
 *
 * DB strategy
 * -----------
 * These guards cover access control and panel isolation, so they must run
 * against a REAL MySQL/MariaDB connection: only there do row locks, column
 * types and unique indexes behave the way a deployment does. A sqlite run
 * would be a false positive, since sqlite has no row-level locking.
 *
 * The suite talks to the dedicated `appgo_qa_test` schema. Each test wraps its work in a transaction that
 * is rolled back on teardown (DatabaseTransactions), so the schema is never
 * mutated and tests never see each other's rows.
 *
 * If the connection is not MySQL, or the schema has not been provisioned, the
 * individual tests skip with a clear reason instead of reporting a false green.
 */
abstract class RegressionTestCase extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'The regression guards require a real MySQL/MariaDB connection '
                . '(row locks, column types, unique indexes). Current driver: '
                . DB::connection()->getDriverName()
            );
        }

        foreach ($this->requiredTables() as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB; provision appgo_qa_test first.");
            }
        }

        // DatabaseTransactions rolls the rows back; it does not roll the cache
        // back. A test that writes a `settings` row leaves the value cached
        // under the file driver, so the next test — and the next whole run,
        // since the file store is on disk — reads a value whose row no longer
        // exists. Start every test from an empty cache.
        Cache::flush();
    }

    /** @return list<string> the tables a test needs; a test of the base alone names only the base's */
    protected function requiredTables(): array
    {
        return ['users'];
    }

    /**
     * Minimal valid user row via the existing factory.
     */
    protected function makeUser(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }
}
