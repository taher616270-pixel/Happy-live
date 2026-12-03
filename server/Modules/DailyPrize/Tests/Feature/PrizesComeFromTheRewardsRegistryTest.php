<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Services\AppFeatureService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Entities\DailyGift;
use Modules\DailyPrize\Support\PrizeTypes;
use Modules\DailyPrize\Transformers\DailyGiftResource;
use Modules\Tasks\Entities\TaskReward;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * Owner 2026-11-05: the rewards a feature gives go through the rewards registry, and a reward whose feature is not installed does not
 * appear. A prize type is offered, named and paid only while the feature that owns it answers; the store and the VIP feature are closed
 * and opened here the way the panel's switch does it.
 */
final class PrizesComeFromTheRewardsRegistryTest extends TestCase
{
    use DatabaseTransactions, FillsRows;

    private function switches(int $on): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['name' => 'Mall', 'status' => $on, 'created_at' => now(), 'updated_at' => now()]);
        AppFeatureService::forgetStatus('mall');
    }

    public function test_a_type_whose_feature_is_closed_is_not_offered_and_one_whose_feature_is_open_is_offered_after_coins_in_the_forms_order(): void
    {
        $this->switches(0);
        $this->assertArrayNotHasKey('ware', PrizeTypes::offered(), 'the store is closed: no store prize in the form');
        $this->assertArrayHasKey('coins', PrizeTypes::offered(), 'coins need only the wallet');

        $this->switches(1);
        $offered = array_keys(PrizeTypes::offered());
        $this->assertContains('ware', $offered);
        $this->assertLessThan(array_search('coins', $offered, true), array_search('ware', $offered, true), 'the order the form has always had');
    }

    public function test_the_form_field_of_each_offered_type_is_the_one_its_owner_picker_declares(): void
    {
        $this->switches(1);

        $this->assertSame('target3', PrizeTypes::field('coins'));
        $this->assertSame('target1', PrizeTypes::field('ware'));
        $this->assertArrayHasKey('target1', PrizeTypes::fields());
    }

    public function test_a_gift_of_a_closed_feature_names_nothing_in_the_app_and_cannot_be_saved(): void
    {
        $ware = $this->fillRow('wares', ['name' => 'Golden Wing', 'enable' => 1, 'type' => 5, 'get_type' => 4, 'expire' => 30, 'num' => 1]);
        $gift = (new DailyGift())->forceFill(['gift_type' => 'ware', 'target' => (string) $ware, 'expire' => 5]);

        $this->switches(1);
        $this->assertSame('Golden Wing', $gift->prizeLabel()['name']);
        $this->assertSame('Golden Wing for 5 days', (new DailyGiftResource($gift))->toArray(request())['name']);
        $this->assertSame([], PrizeTypes::refusal('ware', (string) $ware, 5));

        $this->switches(0);
        $this->assertNull($gift->prizeLabel(), 'the store is closed: the item has no name to give');
        $this->assertSame('', (new DailyGiftResource($gift))->toArray(request())['name'], 'and the week still answers, naming no feature');
        $this->assertNotSame([], PrizeTypes::refusal('ware', (string) $ware, 5), 'a prize nobody could pay is refused at the save');
    }

    public function test_a_coin_prize_needs_a_positive_whole_amount_and_no_days(): void
    {
        $this->assertSame([], PrizeTypes::refusal('coins', '500', null));
        $this->assertArrayHasKey('target3', PrizeTypes::refusal('coins', '0', null));
        $this->assertArrayHasKey('target3', PrizeTypes::refusal('coins', 'abc', null));
        $this->assertFalse(PrizeTypes::hasDays('coins'));
    }

    public function test_a_task_reward_is_named_by_the_same_registry(): void
    {
        $this->switches(0);
        $this->assertNull((new TaskReward())->forceFill(['type' => 'ware', 'target' => '1'])->prizeLabel());
        $this->assertNull((new TaskReward())->forceFill(['type' => 'coins', 'target' => '10'])->prizeLabel(), 'coins have no item to name');
    }
}
