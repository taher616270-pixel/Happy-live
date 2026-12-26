<?php

declare(strict_types=1);

namespace Tests\Feature\Testing;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesScratchDatabase;
use Tests\TestCase;

/**
 * The CI's MySQL user of a feature run may create only databases whose name starts with its test database (appgo_test_fxs…), so a scratch
 * database named `appgo_<prefix>_scratch_…` was refused there and every test of the harness failed. The scratch database carries the name of
 * the test database it replaces, and is gone after the drop.
 */
final class ScratchDatabaseIsNamedAfterTheTestDatabaseTest extends TestCase
{
    use UsesScratchDatabase;

    protected function tearDown(): void
    {
        $this->dropScratchDatabase();
        parent::tearDown();
    }

    public function test_the_scratch_database_starts_with_the_name_of_the_test_database_and_is_gone_after_the_drop(): void
    {
        $testDatabase = (string) config('database.connections.' . config('database.default') . '.database');

        $this->createScratchDatabase('naming');

        $scratch = DB::connection()->getDatabaseName();
        $this->assertSame('naming_scratch', config('database.default'), 'the scratch connection is the default while the test runs');
        $this->assertStringStartsWith($testDatabase . '_scratch_', $scratch, 'the scratch database is named after the test database');
        $this->assertSame(1, count(DB::select('SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?', [$scratch])), 'the scratch database was created');

        $this->dropScratchDatabase();

        $this->assertSame($testDatabase, DB::connection()->getDatabaseName(), 'the test database is the default again');
        $this->assertSame([], DB::select('SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?', [$scratch]), 'the scratch database is dropped');
    }
}
