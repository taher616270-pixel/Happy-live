<?php

namespace Modules\Mall\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Support\WareUsage;
use Modules\Mall\Tests\Support\LogsInAsWareDeleter;
use Modules\Mall\Tests\Support\RequiresFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision 2026-11-04, the real pair: the Rewards feature registers in the store's WareUsage and asks the feature that pays a prize (here
 * the ranking prizes) where a product sits. Runs when both are installed; the store alone is judged by WareInUseDeleteTest.
 */
class WareInUseByRankingRewardTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInAsWareDeleter;
    use ProvisionsAdminRbac;
    use RequiresFeatures;

    protected array $needsFeatures = ['Rewards', 'RankingReward'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->openTheStoreAndLogInAsWareDeleter();
        $this->assertContains('rewards', WareUsage::owners(), 'Rewards registers its question in the store');
    }

    /** a rank 1 range of a daily charm board paying one prize; returns [ranking type id, ranking_rewards id] */
    private function prize(string $kind, int $target): array
    {
        $typeId = DB::table('ranking_types')->insertGetId(['type' => 'charm', 'schedule' => 'daily', 'created_at' => now(), 'updated_at' => now()]);
        $rangeId = DB::table('ranking_ranges')->insertGetId(['ranking_type_id' => $typeId, 'min' => 1, 'max' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $rewardId = DB::table('ranking_rewards')->insertGetId([
            'ranking_range_id' => $rangeId, 'target_type' => $kind, 'target' => (string) $target, 'expire_days' => 7,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$typeId, $rewardId];
    }

    public function test_a_product_paid_as_a_ranking_prize_is_refused_and_the_board_is_named(): void
    {
        $id = $this->qaWare();
        [$typeId] = $this->prize('ware', $id);

        $response = $this->delete("/admin/wares/{$id}");

        $response->assertStatus(200);
        $response->assertJson(['status' => false]);
        $message = $response->json('message');
        $this->assertStringContainsString("#{$id}", $message);
        $this->assertStringContainsString('charm / daily / 1-1', $message, 'the board, its period and the place range');
        $this->assertStringContainsString("ranking-types/{$typeId}/edit", $message, 'the link to the screen that edits it');
        $this->assertDatabaseHas('wares', ['id' => $id]);
    }

    public function test_after_the_prize_is_removed_the_product_is_deleted(): void
    {
        $id = $this->qaWare();
        [, $rewardId] = $this->prize('ware', $id);
        $this->delete("/admin/wares/{$id}")->assertJson(['status' => false]);

        DB::table('ranking_rewards')->where('id', $rewardId)->delete();

        $this->delete("/admin/wares/{$id}")->assertJson(['status' => true]);
        $this->assertDatabaseMissing('wares', ['id' => $id]);
    }

    public function test_a_batch_with_one_prize_product_deletes_nothing(): void
    {
        $used = $this->qaWare();
        $free = $this->qaWare();
        $this->prize('ware', $used);

        $this->delete("/admin/wares/{$free},{$used}")->assertJson(['status' => false]);

        $this->assertDatabaseHas('wares', ['id' => $used]);
        $this->assertDatabaseHas('wares', ['id' => $free]);
    }

    public function test_a_prize_of_another_kind_with_the_same_number_does_not_hold_the_product(): void
    {
        $id = $this->qaWare();
        $this->prize('coins', $id);
        $this->prize('vip', $id);

        $this->delete("/admin/wares/{$id}")->assertJson(['status' => true]);

        $this->assertDatabaseMissing('wares', ['id' => $id]);
    }

    public function test_a_switched_off_product_paid_as_a_prize_is_refused_on_delete_too(): void
    {
        $id = $this->qaWare(['enable' => 0]);
        $this->prize('ware', $id);

        $this->delete("/admin/wares/{$id}")->assertJson(['status' => false]);

        $this->assertDatabaseHas('wares', ['id' => $id]);
    }
}
