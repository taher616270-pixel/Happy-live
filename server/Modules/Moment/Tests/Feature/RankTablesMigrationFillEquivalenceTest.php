<?php

namespace Modules\Moment\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Moment\Services\MomentScores;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The migration f_moments_rank_tables fills the score of every moment with its own statements (a migration holds no application code).
 * They must write exactly what MomentScores::rescore() wrote when the migration called it, for the same rows at the same instant.
 */
class RankTablesMigrationFillEquivalenceTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('f_moments__scores')) {
            $this->markTestSkipped('needs the MySQL schema with the ranking tables');
        }
    }

    private function snapshot(): array
    {
        return DB::table('f_moments__scores')->orderBy('moment_id')->get()->map(fn ($r) => (array) $r)->all();
    }

    public function test_the_migrations_own_fill_writes_the_same_rows_as_the_rescore_it_used_to_call(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-10 12:00:00'));
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $users[] = $this->appUser()->id;
        }
        $ids = [];
        foreach ([[2, 1], [0, 30], [100, 700], [5, 0]] as $k => [$hours, $views]) {
            $at = now()->subHours($hours);
            $id = (int) DB::table('moment')->insertGetId(['user_id' => $users[0], 'description' => 'm', 'views_count' => $views, 'created_at' => $at, 'updated_at' => $at]);
            foreach (array_slice($users, 0, $k) as $u) {
                DB::table('moment_user_likes')->insert(['moment_id' => $id, 'user_id' => $u]);
                DB::table('moment_user_comments')->insert(['moment_id' => $id, 'user_id' => $u, 'comment' => 'c', 'created_at' => $at, 'updated_at' => $at]);
                DB::table('f_moments__shares')->insert(['moment_id' => $id, 'user_id' => $u, 'created_at' => $at]);
            }
            if ($k === 2) {
                DB::table('f_moments__gift_values')->insert([['moment_id' => $id, 'user_id' => $users[0], 'coins' => 12345, 'created_at' => $at], ['moment_id' => $id, 'user_id' => $users[1], 'coins' => 5, 'created_at' => $at]]);
            }
            $ids[] = $id;
        }
        // a drifted row and a missing row, as a database that lived a while has them
        DB::table('f_moments__scores')->delete();
        DB::table('f_moments__scores')->insert(['moment_id' => $ids[0], 'likes_n' => 99, 'points' => 1, 'score' => 1]);

        $migration = require dirname(__DIR__, 2) . '/Database/Migrations/2026_11_08_100000_f_moments_rank_tables.php';
        $fill = new \ReflectionMethod($migration, 'fill');
        $fill->setAccessible(true);
        $fill->invoke($migration);
        $fromMigration = $this->snapshot();

        DB::table('f_moments__scores')->delete();
        DB::table('f_moments__scores')->insert(['moment_id' => $ids[0], 'likes_n' => 99, 'points' => 1, 'score' => 1]);
        app(MomentScores::class)->rescore();
        $fromRescore = $this->snapshot();

        Carbon::setTestNow();
        $this->assertSame($fromRescore, $fromMigration);
        $this->assertGreaterThanOrEqual(4, count($fromMigration));

        // the numbers as they were written down: 2 likes + 2 x 2 comments + 3 x 2 shares + 0.1 x 700 views + 2 x log10(1 + 12350)
        $row = collect($fromMigration)->firstWhere('moment_id', $ids[2]);
        $this->assertEqualsWithDelta(2 + 4 + 6 + 70 + 2 * log10(12351), (float) $row['points'], 1e-9);
        $this->assertEqualsWithDelta($row['points'] / (100 + 2) ** 1.5, (float) $row['score'], 1e-4);
    }
}
