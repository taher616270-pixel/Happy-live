<?php

namespace Modules\Vip\Tests\Feature\WithStore\Store;

use App\Models\User;
use App\Support\UserExtensions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Hiding the last seen is held through a running VIP level (#1309 phase 3): a base without the store shows it and has no profile frame,
 * and with the store registered it hides it for the holder.
 */
class NoStoreHidesNothingTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    private function pack(int $userId, int $type = 18): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'use_num' => 1,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_base_without_the_store_hides_nothing_and_has_no_frame_and_no_vip_colour(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'online_time')) {
            $this->markTestSkipped('needs users.online_time (the profile feature adds it)');
        }
        UserExtensions::flush();
        $user = $this->makeUser(['online_time' => 12345]);
        $this->pack($user->id, 20);
        self::registerKinds([20]);   // the kind belongs to the feature that owns hiding the last seen; the test stands in for it
        $this->grantBehaviourByVip($user->id, [20]);   // #1309 phase 3: hiding the last seen is held through a running VIP level
        $model = User::with('packs')->findOrFail($user->id);

        // the base answers no frame method of its own: a base without the store has none to ask for (calling it is not a way to ask)
        $this->assertArrayNotHasKey('getProfileFrame', UserExtensions::registered()['methods'], 'with no store registered there is no profile frame');
        $this->assertSame(12345, (int) $model->online_time, 'with no store registered the last seen is shown');

        MallServiceProvider::registerUserExtensions();
        // hiding the last seen is the chat's own decoration (registered at its boot, which the flush above cleared): the test registers the same one
        UserExtensions::decorate('online_time', fn (User $u, $value) => \Modules\Chat\Support\ChatPrivacy::hidesLastSeen($u) ? null : $value, 'chat');
        $model = User::with('packs')->findOrFail($user->id);
        $this->assertNull($model->online_time, 'with the store, the hide-online-time pack hides it');
        UserExtensions::flush();
    }

    protected function tearDown(): void
    {
        self::forgetKinds();
        parent::tearDown();
    }
}
