<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Contracts\VipBag;
use Modules\Vip\Admin\Support\VipWareFormFields;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Services\PrivilegeGate;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Tests\TestCase;

/**
 * The gift banner is a VIP item privilege (kind 40, the Gifts feature registers it): `vip.privilege_item(userId, kind)` answers the
 * picture of the product the user's running level gives, the product form of the kind shows a picture and an animation only, and the
 * kind's packs are written and follow the VIP's main switch exactly as the VIP icon's do.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
final class VipItemPrivilegeCallTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;
    use \Modules\Vip\Tests\Support\RequiresTheStore;
    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    private const KIND = 40;

    protected array $needsFeatures = ['Vip'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // a Gifts installed in the same run already holds the number: the test takes it over, and gives it back in tearDown
        PanelSlots::forget(PrivilegeKinds::PLACE, (string) self::KIND);
        PrivilegeKinds::register(self::KIND, 'test', ['mode' => 'item', 'name' => 'kind 40']);
        PrivilegeGate::make()->forget();
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(PrivilegeKinds::PLACE, (string) self::KIND);
        parent::tearDown();
    }

    private function levelOf(int $userVipId): int
    {
        return (int) DB::table('users_vips')->where('id', $userVipId)->value('level');
    }

    private function product(int $level, int $type, array $over = []): int
    {
        return (int) DB::table('wares')->insertGetId($over + [
            'name' => 'qa-item-' . uniqid(), 'type' => $type, 'get_type' => 1, 'level' => $level, 'enable' => 1, 'is_active_for_vip' => 1,
            'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => 'qa/b.png', 'img2' => 'qa/b.svga', 'image_type' => 'svga',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    public function test_it_answers_the_animation_of_the_product_of_his_level(): void
    {
        $user = $this->user();
        $uv = $this->grantBehaviourByVip($user->id, [self::KIND]);
        $this->product($this->levelOf($uv), self::KIND);

        $this->assertSame(['img' => 'qa/b.svga', 'type' => 'svga'], PrivilegeGate::make()->item($user->id, self::KIND));
    }

    public function test_a_product_with_a_picture_only_answers_the_picture_as_png(): void
    {
        $user = $this->user();
        $uv = $this->grantBehaviourByVip($user->id, [self::KIND]);
        $this->product($this->levelOf($uv), self::KIND, ['img2' => null, 'image_type' => null]);

        $this->assertSame(['img' => 'qa/b.png', 'type' => 'png'], PrivilegeGate::make()->item($user->id, self::KIND));
    }

    public function test_the_highest_running_level_with_a_product_wins(): void
    {
        $user = $this->user();
        $low = $this->levelOf($this->grantBehaviourByVip($user->id, [self::KIND]));
        $high = $this->levelOf($this->grantBehaviourByVip($user->id, [self::KIND]));
        $this->assertGreaterThan($low, $high);
        $this->product($low, self::KIND, ['img2' => 'qa/low.svga']);
        $this->product($high, self::KIND, ['img2' => 'qa/high.svga']);

        $this->assertSame('qa/high.svga', PrivilegeGate::make()->item($user->id, self::KIND)['img']);
    }

    public function test_a_higher_level_with_no_product_hands_over_to_the_lower_one_that_has_one(): void
    {
        $user = $this->user();
        $low = $this->levelOf($this->grantBehaviourByVip($user->id, [self::KIND]));
        $this->grantBehaviourByVip($user->id, [self::KIND]);
        $this->product($low, self::KIND, ['img2' => 'qa/low.svga']);

        $this->assertSame('qa/low.svga', PrivilegeGate::make()->item($user->id, self::KIND)['img']);
    }

    public function test_a_disabled_product_or_one_the_vip_does_not_run_is_not_answered(): void
    {
        $user = $this->user();
        $level = $this->levelOf($this->grantBehaviourByVip($user->id, [self::KIND]));
        $id = $this->product($level, self::KIND, ['enable' => 0]);
        $this->assertNull(PrivilegeGate::make()->item($user->id, self::KIND), 'disabled in the store');

        DB::table('wares')->where('id', $id)->update(['enable' => 1, 'is_active_for_vip' => 0]);
        PrivilegeGate::make()->forget();
        $this->assertNull(PrivilegeGate::make()->item($user->id, self::KIND), 'not active for the VIP');
    }

    public function test_an_ended_deleted_or_switched_off_vip_answers_nothing(): void
    {
        foreach (['ended' => ['expire' => time() - 100], 'deleted' => ['deleted_at' => now()], 'main off' => ['is_used' => 0]] as $case => $row) {
            $user = $this->user();
            $uv = $this->grantBehaviourByVip($user->id, [self::KIND]);
            $this->product($this->levelOf($uv), self::KIND);
            $this->assertNotNull(PrivilegeGate::make()->item($user->id, self::KIND), "{$case}: control, running first");

            DB::table('users_vips')->where('id', $uv)->update($row);
            PrivilegeGate::make()->forget();
            $this->assertNull(PrivilegeGate::make()->item($user->id, self::KIND), $case);
        }
    }

    public function test_no_vip_no_user_and_an_unregistered_kind_answer_nothing(): void
    {
        $user = $this->user();
        $this->assertNull(PrivilegeGate::make()->item($user->id, self::KIND));
        $this->assertNull(PrivilegeGate::make()->item(0, self::KIND));
        $this->assertNull(PrivilegeGate::make()->item(null, self::KIND));

        $holder = $this->user();
        $this->product($this->levelOf($this->grantBehaviourByVip($holder->id, [self::KIND])), self::KIND);
        $this->assertNotNull(PrivilegeGate::make()->item($holder->id, self::KIND), 'control');
        PanelSlots::forget(PrivilegeKinds::PLACE, (string) self::KIND);
        PrivilegeGate::make()->forget();
        $this->assertNull(PrivilegeGate::make()->item($holder->id, self::KIND), 'the feature that owns the kind is not installed');
    }

    public function test_a_switch_kind_has_no_product_to_answer(): void
    {
        self::registerKinds([14]);
        $user = $this->user();
        $level = $this->levelOf($this->grantBehaviourByVip($user->id, [14]));
        $this->product($level, 14);
        PrivilegeGate::make()->forget();

        $this->assertNull(PrivilegeGate::make()->item($user->id, 14));
    }

    public function test_the_feature_call_answers_the_same_for_an_id_and_for_a_user(): void
    {
        $user = $this->user();
        $this->product($this->levelOf($this->grantBehaviourByVip($user->id, [self::KIND])), self::KIND);

        $this->assertSame('vip', FeatureCalls::registered()['vip.privilege_item'] ?? null);
        $expected = ['img' => 'qa/b.svga', 'type' => 'svga'];
        $this->assertSame($expected, FeatureCalls::call('vip.privilege_item', null, $user->id, self::KIND));
        $this->assertSame($expected, FeatureCalls::call('vip.privilege_item', null, $user, self::KIND));
        $this->assertNull(FeatureCalls::call('vip.privilege_item', null, $this->user()->id, self::KIND));
    }

    public function test_the_product_form_of_the_kind_shows_a_picture_and_an_animation_only(): void
    {
        $this->assertSame([VipWareFormFields::PICTURE, VipWareFormFields::ANIMATION], VipWareFormFields::groups(self::KIND));
        $this->assertFalse(VipWareFormFields::has(self::KIND, VipWareFormFields::HALF));
        $this->assertFalse(VipWareFormFields::has(self::KIND, VipWareFormFields::KEY));
        $this->assertContains('half_image_profile', VipWareFormFields::foreign(self::KIND));
        $this->assertContains('key_json', VipWareFormFields::foreign(self::KIND));
        $this->assertNotContains('img2', VipWareFormFields::foreign(self::KIND));
    }

    public function test_the_pack_of_the_kind_is_written_like_the_icons_and_follows_the_vip_switch(): void
    {
        $user = $this->user();
        $uvId = $this->grantBehaviourByVip($user->id, [self::KIND]);
        $level = $this->levelOf($uvId);
        $banner = $this->product($level, self::KIND);
        $icon = $this->product($level, PrivilegeKinds::ICON, ['img2' => null, 'image_type' => null]);
        $frame = $this->product($level, 4);
        $bag = app(VipBag::class);

        $bag->give($user, $uvId, $level, [self::KIND, PrivilegeKinds::ICON, 4], 'qa-test', time() + 86400 * 5, true);

        $packs = DB::table('packs')->where('vip_user_id', $uvId)->get()->keyBy('type');
        $this->assertSame([4, 10, self::KIND], $packs->keys()->map(fn ($k) => (int) $k)->sort()->values()->all(), 'one pack per item kind, the new kind among them');
        $this->assertSame($banner, (int) $packs[self::KIND]->target_id);
        foreach ([self::KIND, PrivilegeKinds::ICON] as $type) {
            $this->assertSame(1, (int) $packs[$type]->get_type, "type {$type}");
            $this->assertSame(1, (int) $packs[$type]->is_used, "type {$type}: on with a VIP that is on");
            $this->assertSame((int) $packs[PrivilegeKinds::ICON]->expire, (int) $packs[$type]->expire, "type {$type}: the clock is the subscription's");
            $this->assertSame($user->id, (int) $packs[$type]->user_id);
        }
        $this->assertSame($frame, (int) $packs[4]->target_id, 'the other kinds are written as before');

        // the second activation reuses the pack, it does not write another
        $bag->give($user, $uvId, $level, [self::KIND], 'qa-test', time() + 86400 * 5, true);
        $this->assertSame(1, DB::table('packs')->where('vip_user_id', $uvId)->where('type', self::KIND)->count());

        // the VIP's main button off takes the kind's pack off with the icon's, on puts both back
        VipCommon::deactivateVip(UserVip::findOrFail($uvId));
        foreach ([self::KIND, PrivilegeKinds::ICON] as $type) {
            $this->assertSame(0, (int) DB::table('packs')->where('vip_user_id', $uvId)->where('type', $type)->value('is_used'), "type {$type}: off with the VIP");
        }
        DB::table('users_vips')->where('id', $uvId)->update(['is_used' => 1]);
        $bag->putOnAll($user, $uvId);
        foreach ([self::KIND, PrivilegeKinds::ICON] as $type) {
            $this->assertSame(1, (int) DB::table('packs')->where('vip_user_id', $uvId)->where('type', $type)->value('is_used'), "type {$type}: back on with the VIP");
        }
    }

    public function test_a_vip_that_is_not_on_gives_the_pack_off(): void
    {
        $user = $this->user();
        $uvId = $this->grantBehaviourByVip($user->id, [self::KIND]);
        $level = $this->levelOf($uvId);
        $this->product($level, self::KIND);

        app(VipBag::class)->give($user, $uvId, $level, [self::KIND], 'qa-test', time() + 86400 * 5, false);

        $this->assertSame(0, (int) DB::table('packs')->where('vip_user_id', $uvId)->where('type', self::KIND)->value('is_used'));
    }
}
