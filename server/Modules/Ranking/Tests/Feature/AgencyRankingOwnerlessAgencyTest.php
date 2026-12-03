<?php

namespace Modules\Ranking\Tests\Feature;

use Modules\AgencyApp\Transformers\Api\V1\NewAgencyRankingResource;
use App\Models\User;
use Modules\Ranking\Repositories\RankingRepository;
use Modules\Ranking\Services\RankingVisibility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Modules\Ranking\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/**
 * a client, 09-14 to 09-16: 7 x `getMonthlyDiamondReceivedForAgency() on null` on
 * POST api/ranking, and 4 of its 7 agencies have an app_owner_id pointing at a
 * deleted user (issue #118).
 *
 * An agency with no owner is a legal state (the seat stays vacant, 09-01 rule).
 * The agency tab wrapped `$agency->owner` in MyDataForAgencyResource
 * unconditionally; on null it calls a method on nothing, and one such agency
 * anywhere in the top N turned the whole board into a 500 for every reader.
 */
class AgencyRankingOwnerlessAgencyTest extends TestCase
{
    use RequiresFeatures;

    /** the agency board is the agencies feature's: this test judges the ranking with it installed */
    protected array $needsFeatures = ['AgencyApp'];

    use DatabaseTransactions;

    public static function owners(): array
    {
        return [
            'owner soft-deleted'  => ['soft'],
            'owner row gone'      => ['gone'],
        ];
    }

    #[DataProvider('owners')]
    public function test_the_board_renders_with_an_agency_whose_owner_was_deleted(string $how): void
    {
        Cache::flush();

        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $liveOwner = User::factory()->create();

        $ownerless = DB::table('agencies')->insertGetId([
            'name' => 'QA-OWNERLESS-' . uniqid(), 'type' => 1,
            'app_owner_id' => $owner->id, 'agency_manger_id' => $owner->id,
        ]);
        $owned = DB::table('agencies')->insertGetId([
            'name' => 'QA-OWNED-' . uniqid(), 'type' => 1,
            'app_owner_id' => $liveOwner->id, 'agency_manger_id' => $liveOwner->id,
        ]);

        if ($how === 'soft') {
            $owner->delete();
        } else {
            DB::table('users')->where('id', $owner->id)->delete();
        }

        $data = app(RankingRepository::class)->hydrateAgencyRanking([
            ['member' => (string) $owned, 'score' => 500.0],
            ['member' => (string) $ownerless, 'score' => 300.0],
        ]);

        // Once as a stranger (identity only) and once as an agency owner, who
        // is shown the score: both branches build the owner card. The manager
        // column stopped being a second source of that grant on 2026-09-18
        // (#100) - it mirrors app_owner_id now - so the second viewer is the
        // owner of the other agency on the board.
        foreach ([$viewer->id, $liveOwner->id] as $viewerId) {
            $visibility = RankingVisibility::forViewer($viewerId);
            $this->app->instance(RankingVisibility::class, $visibility);
            // the agency resource asks the port, which the ranking feature binds scoped to the first viewer it served
            $this->app->instance(\Modules\Ranking\Ports\ScoreVisibility::class, $visibility);

            $rows = json_decode(json_encode(NewAgencyRankingResource::collection($data)->toArray(request())), true);

            $this->assertCount(2, $rows);
            $this->assertSame($liveOwner->id, $rows[0]['owner']['id']);
            $this->assertSame($ownerless, $rows[1]['id']);
            $this->assertSame(0, $rows[1]['owner']['id'], 'a vacant seat reads as the same empty owner card as the agency screens');
            $this->assertSame('', $rows[1]['owner']['name']);
        }
    }
}
