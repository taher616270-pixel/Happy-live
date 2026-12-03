<?php

namespace Modules\Ranking\Tests\Feature;

use Modules\Ranking\Repositories\RankingRepository;
use Modules\Ranking\Services\RankingVisibility;
use Modules\Ranking\Services\RankingService;
use Illuminate\Support\Facades\DB;
use Modules\Ranking\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/**
 * The ranking boards used to publish, for every row, what that person collected
 * (exp / exp_int). Anyone reading the response off the network learned how much
 * every user on the platform earned today, this week and this month.
 *
 * Changing the app to hide the number would have changed nothing: the server was
 * still sending it. So the guard lives here, on the payload:
 *
 *   - a stranger's ABSOLUTE total must not appear anywhere in the board,
 *   - the requester still gets their own score,
 *   - an agency owner still gets the real numbers for their own hosts, which is
 *     the one exception the owner asked for explicitly.
 *
 * The last one matters as much as the first: a security change that quietly
 * breaks the agency dashboards is not a fix, it is a different outage.
 *
 * `gap_to_above` is deliberately NOT part of that guard any more. It ships on
 * every row by the owner's explicit instruction - a board exists to tell each
 * person what it takes to move up, and a column that answers that for one row
 * and stays blank for the other nine answers nothing. The consequence was
 * stated and accepted: differences chain, so one known score reconstructs the
 * column. What is still guarded here is that no absolute total is handed over.
 *
 * Rows are cloned from real users rows so every NOT NULL / UNIQUE column on the
 * live schema is satisfied, then deleted again - the same clone-and-cleanup
 * pattern as AgencyMembersPaginationTest.
 */
class RankingScoreLeakTest extends TestCase
{
    use RequiresFeatures;

    /** Scores chosen to be unmistakable if they ever surface in the JSON. */
    private const LEADER_SCORE   = 987654321;
    private const STRANGER_SCORE = 876543219;
    private const HOST_SCORE     = 765432198;
    private const VIEWER_SCORE   = 654321987;

    private array $userIds = [];

    private ?int $agencyId = null;

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }

        if ($this->agencyId !== null) {
            DB::table('agencies')->where('id', $this->agencyId)->delete();
        }

        $this->userIds = [];
        $this->agencyId = null;

        parent::tearDown();
    }

    public function test_no_other_users_absolute_total_leaves_the_server(): void
    {
        [$viewer, $leader, $stranger, $host] = $this->board();

        $rows = $this->transform($viewer, [
            [$leader, self::LEADER_SCORE],
            [$stranger, self::STRANGER_SCORE],
            [$host, self::HOST_SCORE],
            [$viewer, self::VIEWER_SCORE],
        ]);

        $byId = collect($rows)->keyBy('user_id');

        foreach ([$leader, $stranger] as $outsider) {
            $row = $byId[$outsider];

            foreach (['score', 'score_text', 'exp', 'exp_int', 'remaining', 'remaining_int', 'exp_diff'] as $forbidden) {
                $this->assertArrayNotHasKey(
                    $forbidden,
                    $row,
                    "row for user {$outsider} still carries {$forbidden} - the number is on the wire"
                );
            }
        }

        // The blunt version of the same check: the raw bytes must not contain the
        // strangers' totals at all, under any key name.
        $wire = json_encode($rows);

        $this->assertStringNotContainsString((string) self::LEADER_SCORE, $wire);
        $this->assertStringNotContainsString((string) self::STRANGER_SCORE, $wire);
    }

    /**
     * The owner's complaint, written as a test: "I have to see what every one of
     * these people needs to move up" - every row, not just the reader's, and a
     * step rather than a total.
     */
    public function test_every_row_carries_its_own_step_to_the_row_above(): void
    {
        [$viewer, $leader, $stranger, $host] = $this->board();

        $rows = $this->transform($viewer, [
            [$leader, 1000],
            [$stranger, 900],
            [$host, 900],
            [$viewer, 400],
        ]);

        $byId = collect($rows)->keyBy('user_id');

        $this->assertNull(
            $byId[$leader]['gap_to_above'],
            'rank 1 has nobody above it, so there is no step to print'
        );

        // 100 behind, and passing costs one more than matching.
        $this->assertSame(101, $byId[$stranger]['gap_to_above']);
        $this->assertSame('101', $byId[$stranger]['gap_to_above_text']);

        // A tie is one step, never zero: level with them is not ahead of them.
        $this->assertSame(1, $byId[$host]['gap_to_above']);

        $this->assertSame(501, $byId[$viewer]['gap_to_above']);
        $this->assertTrue($byId[$viewer]['is_me']);
    }

    public function test_the_requester_still_gets_their_own_score(): void
    {
        [$viewer, $leader, $stranger, $host] = $this->board();

        $rows = $this->transform($viewer, [
            [$leader, self::LEADER_SCORE],
            [$stranger, self::STRANGER_SCORE],
            [$viewer, self::VIEWER_SCORE],
        ]);

        $own = collect($rows)->firstWhere('user_id', $viewer);

        $this->assertTrue($own['is_me']);
        $this->assertSame(self::VIEWER_SCORE, $own['score']);
        $this->assertSame(3, $own['rank']);
        $this->assertSame(
            self::STRANGER_SCORE - self::VIEWER_SCORE + 1,
            $own['gap_to_above']
        );
    }

    public function test_an_agency_owner_still_sees_their_own_hosts_numbers(): void
    {
        $this->requireFeatures('AgencyApp');
        [$viewer, $leader, $stranger, $host] = $this->board(withAgency: true);

        $rows = $this->transform($viewer, [
            [$leader, self::LEADER_SCORE],
            [$host, self::HOST_SCORE],
            [$stranger, self::STRANGER_SCORE],
        ]);

        $byId = collect($rows)->keyBy('user_id');

        $this->assertSame(
            self::HOST_SCORE,
            $byId[$host]['score'] ?? null,
            'the agency owner lost sight of their own host - this is the explicit exception'
        );

        // Still scoped: running an agency does not open the rest of the board.
        $this->assertArrayNotHasKey('score', $byId[$stranger]);
        $this->assertArrayNotHasKey('score', $byId[$leader]);
    }

    public function test_gap_is_one_on_a_tie_and_null_at_the_top(): void
    {
        $probe = app(RankingServiceProbe::class);

        $board = [
            ['member' => '10', 'score' => 500.0],
            ['member' => '11', 'score' => 500.0],
            ['member' => '12', 'score' => 100.0],
        ];

        $this->assertNull(
            $probe->gapFrom($board, 1, 500.0),
            'rank 1 has nobody above it'
        );

        // Equal scores are not equal positions: you pass someone by beating them,
        // so a tie is one point away, never zero.
        $this->assertSame(1.0, $probe->gapFrom($board, 2, 500.0));
        $this->assertSame(401.0, $probe->gapFrom($board, 3, 100.0));

        $this->assertNull(
            $probe->gapFrom($board, null, 0.0),
            'someone who is not on the board has no neighbour to chase'
        );
    }

    /**
     * Serialise a board through the real transform, as the endpoint does.
     *
     * @param  array<int, array{0:int, 1:int}>  $members  [user id, score], best first
     * @return array<int, array<string, mixed>>
     */
    private function transform(int $viewerId, array $members): array
    {
        $topN = array_map(
            fn (array $m) => ['member' => (string) $m[0], 'score' => (float) $m[1]],
            $members
        );

        $data = app(RankingRepository::class)->hydrateRanking($topN, 'receiver', 1);

        $this->assertCount(count($members), $data, 'fixture users were not hydrated');

        $rows = app(RankingServiceProbe::class)->transformForTest(
            $data,
            1,
            'user_id',
            'receiver',
            RankingVisibility::forViewer($viewerId)
        );

        return json_decode(json_encode($rows->values()), true);
    }

    /**
     * viewer, leader, stranger, host; with an agency the viewer owns it and the host is its member (the agencies feature's tables).
     *
     * @return array{0:int, 1:int, 2:int, 3:int}
     */
    private function board(bool $withAgency = false): array
    {
        // Built from nothing rather than cloned: every column on users is either
        // nullable or defaulted, and agencies needs only `type`. A fixture that
        // depends on seed data turns into a skip the day the database is empty,
        // and a skipped leak guard is the same as no leak guard.
        $viewer   = $this->makeUser();
        $leader   = $this->makeUser();
        $stranger = $this->makeUser();

        if (! $withAgency) {
            return [$viewer, $leader, $stranger, $this->makeUser()];
        }

        $this->agencyId = DB::table('agencies')->insertGetId([
            'name' => 'TST-RANK-' . uniqid(),
            'type' => 1,
            'app_owner_id' => $viewer,
            'agency_manger_id' => $viewer,
        ]);

        // The strangers must NOT sit in the viewer's agency, or these tests would
        // pass for the wrong reason.
        $host = $this->makeUser(['agency_id' => $this->agencyId]);

        return [$viewer, $leader, $stranger, $host];
    }

    private function makeUser(array $overrides = []): int
    {
        $uniq = uniqid('', true);

        $id = DB::table('users')->insertGetId(array_merge([
            'uid' => 'TSTR' . $uniq,
            'name' => 'rank fixture',
            'email' => 'tst_rank_' . $uniq . '@example.test',
        ], $overrides));

        $this->userIds[] = $id;

        return $id;
    }
}

/**
 * Reaches the two protected seams the guard needs: the transform that builds a
 * board row, and the gap arithmetic. Nothing is stubbed - the production code
 * runs exactly as the endpoint runs it.
 */
class RankingServiceProbe extends RankingService
{
    public function transformForTest($data, $class, $key, $relation, RankingVisibility $visibility)
    {
        $this->transformData($data, $class, $key, $relation, $visibility);

        return $data;
    }

    public function gapFrom(array $topN, ?int $rank, float $score): ?float
    {
        return $this->gapFromFallback($topN, $rank, $score);
    }
}
