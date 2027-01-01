<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Helpers\UserCommon;
use App\Models\User;
use Modules\Mall\Support\Packs\PackGrant;
use Modules\Vip\Support\NullVipGrant;
use Modules\Vip\Support\VipGrant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Services\EloquentVipGrant;
use Tests\TestCase;

/**
 * #1276: the VIP level is given and taken back through the VipGrant port, bound by the VIP feature; the store's PackGrant has no
 * VIP method any more. Real rows: users_vips is written by UserCommon::addVipToUser, exactly as before, and a base without the
 * VIP feature says so in the log instead of staying silent.
 */
final class VipGrantPortTest extends TestCase
{
    use DatabaseTransactions;

    private function ovip(int $expire = 30): OVip
    {
        $id = DB::table('o_vips')->insertGetId([
            'level' => random_int(600, 700), 'name' => 'vg-' . uniqid(), 'price' => 1, 'expire' => $expire, 'img' => 'x.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return OVip::findOrFail($id);
    }

    public function test_the_vip_feature_binds_the_real_grant(): void
    {
        $this->assertInstanceOf(EloquentVipGrant::class, app(VipGrant::class));
    }

    public function test_user_common_gives_and_takes_back_a_real_vip_through_the_port(): void
    {
        $user = User::factory()->create();
        $vip = $this->ovip();

        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7, null, 'vg-test'));
        $this->assertTrue(UserVip::where('user_id', $user->id)->where('vip_id', $vip->id)->exists());

        app(\Modules\Vip\Support\VipGrant::class)->removeVipFromUser($user, $vip->id, 'vg-test');
        $this->assertFalse(UserVip::where('user_id', $user->id)->where('vip_id', $vip->id)->where('receive_type', 'vg-test')->exists());
    }

    public function test_a_level_with_no_usable_duration_is_not_given(): void
    {
        $user = User::factory()->create();
        $vip = $this->ovip(0);
        Log::spy();

        $this->assertFalse(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 0, null, 'vg-nodur'));
        $this->assertFalse(UserVip::where('user_id', $user->id)->exists());
        Log::shouldNotHaveReceived('error', [], 'refused up front: no transaction opened, no failed write to report');
    }

    public function test_a_base_without_the_vip_feature_gives_nothing_and_says_so(): void
    {
        $user = User::factory()->create();
        $vip = $this->ovip();
        $this->app->bind(VipGrant::class, NullVipGrant::class);
        Log::spy();

        $this->assertFalse(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7, null, 'vg-null'));
        app(\Modules\Vip\Support\VipGrant::class)->removeVipFromUser($user, $vip->id, 'vg-null');

        $this->assertFalse(UserVip::where('user_id', $user->id)->exists());
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'vip level was not given'))->once();
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'not taken back'))->once();
    }
}
