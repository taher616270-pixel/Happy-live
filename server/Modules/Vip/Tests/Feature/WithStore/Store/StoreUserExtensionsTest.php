<?php

namespace Modules\Vip\Tests\Feature\WithStore\Store;

use Modules\Mall\Support\UserPackHelper;
use App\Models\User;
use Modules\Mall\Services\Packs\PackAccessService;
use App\Support\UserExtensions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\Feature\Regression\RegressionTestCase;

/** The store's User methods (cut from User.php) answer exactly what the static readers answered, on and off */
class StoreUserExtensionsTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected function setUp(): void
    {
        parent::setUp();
        if ($this->name() !== 'test_the_store_registers_its_four_user_methods_under_its_own_name' && ! \Illuminate\Support\Facades\Schema::hasTable('o_vips')) {
            $this->markTestSkipped('needs the Vip feature installed (o_vips)');
        }
        UserExtensions::flush();
        MallServiceProvider::registerUserExtensions();
        \Modules\Mall\Providers\MallServiceProvider::registerUserRelations();
        \Modules\Mall\Providers\MallServiceProvider::registerUserScopes();
    }

    protected function tearDown(): void
    {
        UserExtensions::flush();
        parent::tearDown();
    }

    private function pack(int $userId, int $type, int $isUsed): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'use_num' => 1,
            'expire' => 0, 'is_used' => $isUsed, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_store_registers_its_four_user_methods_under_its_own_name(): void
    {
        $owners = UserExtensions::registered()['methods'];

        foreach (['getProfileFrameWare'] as $m) {
            $this->assertSame('mall', $owners[$m] ?? null, $m);
        }
        foreach (['hasInPackV2', 'hasColorInPackV2'] as $m) {
            $this->assertSame('mall', $owners[$m] ?? null, $m);
        }
    }

    public function test_has_in_pack_and_color_match_the_static_readers(): void
    {
        $u = $this->makeUser();
        $this->pack($u->id, 18, 1);
        $this->pack($u->id, 21, 0);
        $m = User::with('packs')->find($u->id);

        $this->assertTrue($m->hasInPackV2(18, true));
        $this->assertFalse($m->hasInPackV2(21, true), 'is_used=0 is off when the status is asked');
        $this->assertTrue($m->hasInPackV2(21), 'without the status flag the pack counts');
        $this->assertSame(PackAccessService::hasInPackV2($m->packs, 18, true), $m->hasInPackV2(18, true));
        $this->assertSame(PackAccessService::hasColorInPackV2($m->packs, 21, true), $m->hasColorInPackV2(21, true));
    }

    public function test_the_profile_frame_is_null_without_a_frame_pack_like_the_static_reader(): void
    {
        $m = User::with('packs')->find($this->makeUser()->id);

        $this->assertNull($m->getProfileFrameWare());
        $this->assertSame(UserPackHelper::getProfileFrameWare($m), $m->getProfileFrameWare());
    }

    public function test_a_hard_delete_removes_the_users_packs_and_a_soft_one_keeps_them(): void
    {
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, \Modules\Mall\Listeners\DeleteUserPacks::class);
        $u = $this->makeUser();
        $other = $this->makeUser();
        $this->pack($u->id, 18, 1);
        $this->pack($other->id, 18, 1);

        event(new \App\Events\Users\UserDeleting($u->id, false));
        $this->assertSame(1, \Modules\Mall\Models\Pack::where("user_id", $u->id)->count(), "soft delete keeps the packs");

        event(new \App\Events\Users\UserDeleting($u->id, true));
        $this->assertSame(0, \Modules\Mall\Models\Pack::where("user_id", $u->id)->count());
        $this->assertSame(1, \Modules\Mall\Models\Pack::where("user_id", $other->id)->count(), "only his own");
    }
}
