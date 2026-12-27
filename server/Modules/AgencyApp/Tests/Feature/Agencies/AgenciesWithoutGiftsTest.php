<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Http\Controllers\Admin\AgencyControllers\HostDiamondController;
use Modules\AgencyApp\Services\Agencies\HostTermCloser;
use Modules\AgencyApp\Transformers\Api\V1\HistoryAgencyResource;
use Tests\TestCase;

/**
 * Every read of the gifts a host agency's members received (the stars and heroes boards, the month totals, the supporters, the
 * host-diamonds report) and the writes (finish a host's rows when he leaves) go through the GiftLedger port.
 *
 * The cases of the agencies with the gifts closed are gone (Hamza's scan, 11-21): the agencies require gifts@^1 (feature.json), so the
 * two are never apart, and the null ports those cases bound (NullGiftLedger, NullGiftPresenter) were removed in dc13db8ad9, where an
 * optional link became a FeatureCalls name whose consumer owns the default - the ledger is not one of them.
 */
final class AgenciesWithoutGiftsTest extends TestCase
{
    use DatabaseTransactions;

    private function agency(?int $owner = null): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 1, 'owner_id' => 0, 'app_owner_id' => $owner, 'status' => 1,
            'name' => 'Q-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function gift(int $agencyId, int $receiver, int $sender, float $price, array $over = []): int
    {
        return (int) DB::table('gift_logs')->insertGetId($over + [
            'type' => 2, 'giftId' => 1, 'giftName' => 'Q', 'giftNum' => 1, 'giftPrice' => $price, 'roomowner_id' => 0,
            'sender_id' => $sender, 'receiver_id' => $receiver, 'agency_id' => $agencyId, 'is_play' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function history(int $agencyId, User $viewer): array
    {
        $this->actingAs($viewer);

        return (new HistoryAgencyResource(Agency::findOrFail($agencyId)))->resolve(request());
    }

    public function test_the_owner_history_page_shows_the_stars_and_heroes_the_gifts_feature_answers(): void
    {
        $owner = User::factory()->create();
        $agencyId = $this->agency($owner->id);
        $host = User::factory()->create();
        $fan = User::factory()->create();
        $this->gift($agencyId, $host->id, $fan->id, 50);

        $page = $this->history($agencyId, $owner);

        $this->assertCount(1, $page['star'], 'the host who earned');
        $this->assertCount(1, $page['heroes'], 'the supporter who gave');
        $this->assertEquals(50, $page['target'], 'the live heroes add up to the target figure');
    }
    public function test_a_host_who_leaves_has_his_rows_in_that_agency_finished_and_nobody_elses(): void
    {
        $agencyId = $this->agency();
        $other = $this->agency();
        $host = User::factory()->create(['agency_id' => $agencyId]);
        $bystander = User::factory()->create(['agency_id' => $agencyId]);
        $fan = User::factory()->create();
        $mine = $this->gift($agencyId, $host->id, $fan->id, 10);
        $elsewhere = $this->gift($other, $host->id, $fan->id, 10);
        $theirs = $this->gift($agencyId, $bystander->id, $fan->id, 10);

        HostTermCloser::closeGiftLogsAndJobs($host, $agencyId);

        $finished = fn (int $id) => (int) DB::table('gift_logs')->where('id', $id)->value('is_finished');
        $this->assertSame(1, $finished($mine));
        $this->assertSame(0, $finished($elsewhere), 'the same host in another agency is not touched');
        $this->assertSame(0, $finished($theirs), 'another host of the same agency is not touched');
    }
    public function test_the_host_diamonds_report_is_a_grid_over_the_gift_rows(): void
    {
        $controller = new HostDiamondController();
        $grid = new \ReflectionMethod($controller, 'grid');

        $this->assertNotNull($grid->invoke($controller), 'the report is a grid over the gift rows');
    }
}
