<?php

namespace Modules\Rewards\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use App\Rewards\Rewards;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * A kind whose owner the admin switched off is not offered, not payable and not given. The owners of the older kinds (ware, vip, badge,
 * achievement) register them in the base ports (RewardGrant, RewardPickers), and those two ports never ask the switch: Rewards must,
 * for the owner of the class that registered the kind. The real store and VIP are used, so the control half of each test is the same
 * call with the switch open.
 */
class RewardsClosedOwnerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Mall', 'Vip', 'Achievement'] as $module) {
            if (! (Module::has($module) && Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} feature");
            }
        }
    }

    protected function tearDown(): void
    {
        FeatureSwitch::flush();
        parent::tearDown();
    }

    private function switch(string $slug, bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => $open ? 1 : 0]);
    }

    private function ware(): int
    {
        return (int) DB::table('wares')->insertGetId(['name' => 'Closed owner ware', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 7, 'price' => 500, 'expire' => 30, 'num' => 1, 'img1' => 'a.png', 'img2' => 'a.png', 'show_img' => 'a.png', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function vip(): int
    {
        return (int) DB::table('o_vips')->insertGetId(['level' => random_int(300, 400), 'name' => 'closed-owner-vip-' . uniqid(), 'price' => 100, 'expire' => 30, 'img' => 'ovip/x.png', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(): User
    {
        return User::factory()->create(['coin_balance' => 0, 'notification_id' => null]);
    }

    public function test_a_closed_store_offers_no_ware_pays_none_and_gives_none(): void
    {
        $id = $this->ware();
        $user = $this->user();
        $rewards = app(Rewards::class);

        $this->assertArrayHasKey('ware', $rewards->options('ranking'), 'control: the store is open');
        $this->assertArrayHasKey('ware', $rewards->pickers('ranking'));
        $this->assertTrue($rewards->payable('ranking', 'ware', $id));

        $this->switch('mall', false);

        $this->assertArrayNotHasKey('ware', $rewards->options('ranking'), 'offered');
        $this->assertArrayNotHasKey('ware', $rewards->pickers('ranking'), 'picked');
        $this->assertFalse($rewards->payable('ranking', 'ware', $id), 'payable');
        $out = $rewards->grant('ranking', $user, 'ware', $id, 4, RewardSource::stored('unit'));
        $this->assertFalse($out->isGranted(), 'given');
        $this->assertSame(SkipReason::FeatureClosed, $out->reason());
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->where('target_id', $id)->count(), 'no pack row was written');
        $this->assertSame('Closed owner ware', $rewards->label('ware', $id)['name'], 'the history still names the item');

        $this->switch('mall', true);
        $this->assertTrue($rewards->payable('ranking', 'ware', $id), 'opened again: back');
        $this->assertTrue($rewards->grant('ranking', $user, 'ware', $id, 4, RewardSource::stored('unit'))->isGranted());
        $this->assertSame(1, DB::table('packs')->where('user_id', $user->id)->where('target_id', $id)->count());
    }

    public function test_a_closed_vip_offers_no_tier_pays_none_and_gives_none(): void
    {
        $id = $this->vip();
        $user = $this->user();
        $rewards = app(Rewards::class);

        $this->assertArrayHasKey('vip', $rewards->options('ranking'), 'control: VIP is open');
        $this->assertTrue($rewards->payable('ranking', 'vip', $id));

        $this->switch('vip', false);

        $this->assertArrayNotHasKey('vip', $rewards->options('ranking'));
        $this->assertFalse($rewards->payable('ranking', 'vip', $id));
        $this->assertFalse($rewards->grant('ranking', $user, 'vip', $id, 5, RewardSource::stored('unit'))->isGranted());
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count(), 'no VIP row was written');
    }

    public function test_a_kind_that_has_only_a_picker_follows_the_switch_of_the_picker_class_too(): void
    {
        $rewards = app(Rewards::class);
        $this->assertArrayHasKey('achievement', $rewards->options('ranking'), 'control: the achievements feature is open');

        $this->switch('achievement', false);

        $this->assertArrayNotHasKey('achievement', $rewards->options('ranking'));
        $this->assertArrayNotHasKey('achievement', $rewards->pickers('ranking'));
    }
}
