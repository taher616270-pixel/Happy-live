<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use Modules\AgencyApp\Transformers\Api\V1\NewAgencyRankingResource;
use Modules\Ranking\Repositories\RankingRepository;
use Modules\Ranking\Ports\RankingSources;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * W6 K1 / agencies side of the ranking port: the agency board hydrated by the REAL AgencyAppServiceProvider registration
 * (no flush, no fake RankingSources) over real agency rows, with the shape RankingRepository::hydrateAgencyRanking always gave:
 * rank in the order of the Redis top, gap_to_above = ceil(above - score) + 1 (null for rank 1), `ranker` relation = the Agency with
 * only its board columns, a member with no agency row skipped (and the rank not consumed), an empty top = an empty page of 10.
 */
class AgencyRankingSourceRealRowsTest extends TestCase
{
    use DatabaseTransactions;

    private function agency(string $name, ?int $ownerId = null): int
    {
        return DB::table('agencies')->insertGetId([
            'name' => $name, 'type' => 1, 'notice' => 'n-' . $name, 'phone' => '01' . random_int(10000000, 99999999),
            'app_owner_id' => $ownerId, 'agency_manger_id' => $ownerId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function hydrate(array $top)
    {
        return app(RankingSources::class)->hydrate('agency', $top);
    }

    public function test_the_agency_section_is_served_by_the_agencies_feature(): void
    {
        $page = $this->hydrate([]);

        $this->assertSame(0, $page->total());
        $this->assertSame(10, $page->perPage(), 'an empty top is the empty page of ten');

        $id = $this->agency('W6-A-' . uniqid());
        $this->assertSame(1, $this->hydrate([['member' => (string) $id, 'score' => 5.0]])->total(), 'the section is served (the base alone would answer an empty board)');
    }

    public function test_rows_carry_rank_score_gap_and_the_agency_with_its_board_columns_only(): void
    {
        Cache::flush();
        $owner = User::factory()->create();
        $a = $this->agency('W6-First-' . uniqid(), $owner->id);
        $b = $this->agency('W6-Second-' . uniqid());
        $c = $this->agency('W6-Third-' . uniqid());

        $page = $this->hydrate([
            ['member' => (string) $a, 'score' => 1000.0],
            ['member' => (string) $b, 'score' => 998.5],
            ['member' => (string) $c, 'score' => 998.5],
        ]);

        $rows = $page->items();
        $this->assertCount(3, $rows);
        $this->assertSame(3, $page->perPage(), 'one page holding the whole top');
        $this->assertSame([1, 2, 3], array_map(fn ($r) => $r->rank, $rows));
        $this->assertSame([1000.0, 998.5, 998.5], array_map(fn ($r) => $r->total_gifts, $rows));
        $this->assertNull($rows[0]->gap_to_above, 'nothing above rank 1');
        $this->assertSame(3, $rows[1]->gap_to_above, 'ceil(1.5) + 1');
        $this->assertSame(1, $rows[2]->gap_to_above, 'a tie still needs +1 to pass');
        $this->assertSame([$a, $b, $c], array_map(fn ($r) => $r->ranker->id, $rows));
        $this->assertSame($owner->id, (int) $rows[0]->ranker->app_owner_id);
        $this->assertTrue($rows[0]->ranker->relationLoaded('owner'), 'the owner is eager loaded for the card');
        $this->assertSame(['id', 'name', 'notice', 'phone', 'img', 'app_owner_id'], array_keys($rows[0]->ranker->getAttributes()), 'only the board columns are selected');
    }

    public function test_a_member_without_an_agency_row_is_skipped_and_does_not_take_a_rank(): void
    {
        Cache::flush();
        $a = $this->agency('W6-A-' . uniqid());
        $c = $this->agency('W6-C-' . uniqid());

        $page = $this->hydrate([
            ['member' => (string) $a, 'score' => 500.0],
            ['member' => '987654321', 'score' => 400.0],
            ['member' => (string) $c, 'score' => 300.0],
        ]);

        $rows = $page->items();
        $this->assertSame([$a, $c], array_map(fn ($r) => $r->ranker->id, $rows));
        $this->assertSame([1, 2], array_map(fn ($r) => $r->rank, $rows));
        $this->assertSame(201, $rows[1]->gap_to_above, 'the step is taken from the row above that is shown (500 - 300 + 1)');
        $this->assertSame(3, $page->perPage(), 'perPage counts the Redis top, as before');
        $this->assertSame(2, $page->total());
    }

    public function test_the_hydrated_agencies_are_cached_for_the_same_top(): void
    {
        Cache::flush();
        $a = $this->agency('W6-Cached-' . uniqid());
        $top = [['member' => (string) $a, 'score' => 10.0]];
        $this->hydrate($top);

        DB::table('agencies')->where('id', $a)->update(['name' => 'RENAMED']);

        $this->assertStringStartsWith('W6-Cached-', $this->hydrate($top)->items()[0]->ranker->name, 'the same top within 20 seconds reads the cached agencies');
        $this->assertTrue(Cache::has('rank:hydrate:agency:' . md5((string) $a)));
    }

    public function test_the_repository_and_the_section_present_through_the_agency_resource(): void
    {
        Cache::flush();
        $a = $this->agency('W6-P-' . uniqid());
        $top = [['member' => (string) $a, 'score' => 77.0]];

        $viaRepository = app(RankingRepository::class)->hydrateAgencyRanking($top);
        $this->assertSame($a, $viaRepository->items()[0]->ranker->id, 'the repository answers through the registered section');

        $presented = app(RankingSources::class)->present('agency', $viaRepository);
        $this->assertInstanceOf(\Illuminate\Http\Resources\Json\AnonymousResourceCollection::class, $presented);
        $this->assertSame(NewAgencyRankingResource::class, $presented->collects);
    }
}
