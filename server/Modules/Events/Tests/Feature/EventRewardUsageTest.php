<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Feature;

use App\Models\AppFeature;
use App\Support\FeatureCalls;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The prize an event pays shows up in Rewards' "where is it used" (rewards.used_by), so the owner of an item sees it before deleting it.
 * Every event that pays prizes registers its own reporter; a switched-off event is not asked.
 */
final class EventRewardUsageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        DB::table('rewards')->delete();
        DB::table('weekly_stars')->delete();
    }

    protected function tearDown(): void
    {
        foreach (['weekly_star', 'event_weekly_cp', 'charge_king', 'pk_event'] as $slug) {
            Cache::forget('app_feature_status_' . $slug);
        }
        FeatureSwitch::flush();
        parent::tearDown();
    }

    private function round(string $type): int
    {
        return DB::table('weekly_stars')->insertGetId(['type' => $type, 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(6)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function prize(int $round, string $kind, string $target, int $level = 1): void
    {
        DB::table('rewards')->insert(['weekly_star_id' => $round, 'type' => $kind, 'level' => $level, 'target' => $target, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function used(string $kind, array $ids): array
    {
        return FeatureCalls::call('rewards.used_by', [], $kind, $ids);
    }

    public function test_a_badge_prize_of_each_event_is_reported_with_its_event_and_link(): void
    {
        $star = $this->round('weekly_star');
        $cp = $this->round('weekly_cp');
        $this->prize($star, 'badge', '41', 2);
        $this->prize($cp, 'badge', '42');
        $this->prize($cp, 'coins', '41');
        $chargeEvent = DB::table('charge_events')->insertGetId(['tile' => 't', 'value' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_charges')->insert(['charge_event_id' => $chargeEvent, 'type' => 'badge', 'target' => '43', 'expire' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $rows = collect($this->used('badge', [41, 42, 43, 44]))->keyBy(fn ($r) => $r['feature'] . ':' . $r['target']);

        $this->assertCount(3, $rows, 'the coins prize of the same number and the badge nobody pays are not reported');
        $this->assertSame('Weekly Star / 2', $rows['weekly_star:41']['reward']);
        $this->assertStringEndsWith('/weekly-star/' . $star . '/edit', $rows['weekly_star:41']['url']);
        $this->assertStringEndsWith('/weekly-cp/' . $cp . '/edit', $rows['event_weekly_cp:42']['url']);
        $this->assertSame('Charge King', $rows['charge_king:43']['reward']);
        $this->assertStringEndsWith('/target-events/' . $chargeEvent . '/edit', $rows['charge_king:43']['url']);
    }

    public function test_a_prize_of_a_deleted_round_and_a_switched_off_event_are_not_reported(): void
    {
        $star = $this->round('weekly_star');
        $cp = $this->round('weekly_cp');
        $gone = $this->round('weekly_star');
        DB::table('weekly_stars')->where('id', $gone)->update(['deleted_at' => now()]);
        $this->prize($star, 'badge', '51');
        $this->prize($cp, 'badge', '52');
        $this->prize($gone, 'badge', '53');
        AppFeature::updateOrCreate(['slug' => 'event_weekly_cp'], ['name' => 'event_weekly_cp', 'status' => 0]);
        Cache::forget('app_feature_status_event_weekly_cp');
        FeatureSwitch::flush();

        $this->assertSame([51], array_column($this->used('badge', [51, 52, 53]), 'target'));
    }

    public function test_the_pk_event_reports_its_badge_prize(): void
    {
        if (! Schema::hasTable('pk_rewards')) {
            $this->markTestSkipped('SKIPPED ON PURPOSE: the pk_rewards table does not exist here, because the EventPk module is closed (false) in the default modules_statuses, so its migrations never ran. Run this with EventPk open to cover the pk_event reporter.');
        }
        $event = DB::table('pk_events')->insertGetId(['start_date' => now()->toDateString(), 'end_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pk_rewards')->insert(['pk_event_id' => $event, 'type' => 'badge', 'level' => 1, 'target' => '61', 'pk_type' => 'star', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(['pk_event'], array_column($this->used('badge', [61]), 'feature'));
    }

    public function test_one_read_per_event_for_all_the_targets(): void
    {
        $star = $this->round('weekly_star');
        foreach (range(100, 140) as $id) {
            $this->prize($star, 'badge', (string) $id);
        }
        $this->used('badge', [1]);

        $count = function (array $ids): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $rows = $this->used('badge', $ids);
            $reads = array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'from `rewards`'));
            DB::disableQueryLog();

            return [count($rows), count($reads)];
        };

        [$rows, $reads] = $count(range(100, 140));
        $this->assertSame(41, $rows);
        $this->assertSame($count([100])[1], $reads, 'the reads do not grow with the targets asked');
        $this->assertSame(2, $reads, 'one read of the prizes table per event that owns it (weekly star, weekly cp), whatever the targets');
    }
}
