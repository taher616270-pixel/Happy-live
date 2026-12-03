<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Services\EloquentProfileVisits;
use Tests\TestCase;

/**
 * Three visits at the same moment can make MySQL pick one as the deadlock victim; the statement that writes the pair's row is tried
 * again, up to three times, before the visit fails. The retry only works on the outermost transaction (inside another one Laravel
 * raises the deadlock at once), so this test runs without the wrapping transaction and removes its row by hand. The table has no foreign
 * key, so the pair is of people that do not exist.
 */
final class VisitStampRetriesADeadlockTest extends TestCase
{
    private const OWNER = 9_300_001;

    private const VISITOR = 9_300_002;

    protected function tearDown(): void
    {
        DB::table('profile_visitors')->where('user_id', self::OWNER)->delete();
        parent::tearDown();
    }

    private function stamp(): bool
    {
        $visits = app(EloquentProfileVisits::class);
        $method = new \ReflectionMethod($visits, 'stamp');

        return $method->invoke($visits, self::OWNER, self::VISITOR);
    }

    private function failTheFirst(int $times, int &$statements): void
    {
        $failed = 0;
        DB::listen(function ($query) use ($times, &$failed, &$statements): void {
            if (! str_contains($query->sql, 'ON DUPLICATE KEY UPDATE') || ! str_contains($query->sql, 'profile_visitors')) {
                return;
            }
            $statements++;
            if ($failed < $times) {
                $failed++;
                throw new QueryException($query->connectionName, $query->sql, $query->bindings, new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }
        });
    }

    public function test_a_deadlock_between_visits_is_tried_again_up_to_three_times(): void
    {
        $statements = 0;
        $this->failTheFirst(2, $statements);

        $this->assertTrue($this->stamp(), 'the third try goes through, and the new pair is the first visit of its day');

        $this->assertSame(3, $statements, 'two victims, then the one that wrote');
        $this->assertSame(1, DB::table('profile_visitors')->where('user_id', self::OWNER)->count(), 'the tries that lost left nothing behind');
    }

    public function test_a_visit_that_keeps_losing_fails_after_the_third_try(): void
    {
        $statements = 0;
        $this->failTheFirst(10, $statements);

        try {
            $this->stamp();
            $this->fail('the third deadlock must surface');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Deadlock', $e->getMessage());
        }

        $this->assertSame(3, $statements, 'three tries, not more');
        $this->assertSame(0, DB::table('profile_visitors')->where('user_id', self::OWNER)->count());
    }
}
