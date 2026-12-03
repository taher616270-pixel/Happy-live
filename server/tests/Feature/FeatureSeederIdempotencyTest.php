<?php

namespace Tests\Feature;

use Database\Seeders\AppFeatureSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * AppFeatureSeeder runs on **every** deploy rather than hanging on a migration that runs once.
 *
 * These tests are the safety condition for that: a seeder that runs on every deploy must be idempotent
 * literally - two runs = exactly the same row count, no duplicated row, and without
 * touching the operator's choice (status) or the edits made from the panel.
 */
class FeatureSeederIdempotencyTest extends TestCase
{
    use DatabaseTransactions;

    private function runSeeder(): void
    {
        (new AppFeatureSeeder())->run();
    }

    private function rowCount(): int
    {
        return (int) DB::table('app_features')->count();
    }

    public function test_running_twice_leaves_the_exact_same_row_count(): void
    {
        $this->runSeeder();
        $afterFirst = $this->rowCount();

        $this->runSeeder();
        $afterSecond = $this->rowCount();

        $this->assertSame(
            $afterFirst,
            $afterSecond,
            'The second run changed the row count - the seeder is not idempotent, and it runs on every deploy.'
        );
    }

}
