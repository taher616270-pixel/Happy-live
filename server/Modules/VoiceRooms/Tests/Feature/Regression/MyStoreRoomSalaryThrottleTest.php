<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\VoiceRooms\Helpers\RoomHelper;
use Modules\RoomTarget\Entities\RoomTarget;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;

/**
 * The my-store load (UserInfoSections section my_store) used to be guarded end-to-end by a single
 * 'cache-data-mystore-{id}' key that covered BOTH
 * HostEarningsService::calculateTarget() and
 * RoomSalaryRecompute::calculate(). An earlier fix
 * (ReadEndpointMustNotMoveMoneyTest) removed the first call and its
 * key entirely, but left calculate() with no throttle of its own —
 * myStore() is reached from GET /api/my-store AND GET /api/bootstrap (every
 * app cold start), so every single hit recomputed a room's salary tier.
 *
 * This does not move wallet money (calculate only writes
 * room_target_earnings, which nothing observes into a wallet credit), so it cannot
 * be caught by a wallet-balance assertion. It is caught here by proving that
 * a second myStore() call inside the 30s window does not re-read the room's
 * updated coin total.
 */
#[Group('needs:RoomTarget')]
class MyStoreRoomSalaryThrottleTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['rooms', 'room_targets', 'room_target_earnings', 'users_wallets', 'wallet_logs'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->fail("required table `{$table}` missing in the test DB.");
            }
        }

        DB::table('room_targets')->delete();
    }

    private function insertRoom(int $ownerId, int $totalGameCoins): int
    {
        return DB::table('rooms')->insertGetId([
            'numid'            => RoomHelper::generateUniqueNumid(),
            'uid'              => $ownerId,
            'room_name'        => 'QA room',
            'room_status'      => '1',
            'total_game_coins' => $totalGameCoins,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);
    }

    private function openMyStore($user): void
    {
        $user->loadMissing(\App\Support\UserInfoSections::relationsFor('my_store', ['userWallet']));
        \App\Support\UserInfoSections::loaded('my_store', $user);
    }

    public function test_a_second_my_store_call_inside_the_window_does_not_recompute_the_room_tier(): void
    {
        $host = $this->makeUser(['type_user' => 1]);

        RoomTarget::create(['coins' => 100, 'usd' => 5]);
        RoomTarget::create(['coins' => 200_000, 'usd' => 50]);

        $roomId = $this->insertRoom($host->id, 100);

        
        $this->openMyStore($host->fresh());

        $firstPass = DB::table('room_target_earnings')->where('room_id', $roomId)->first();
        $this->assertNotNull($firstPass, 'The first call must compute a room salary row.');
        $this->assertSame(5, (int) $firstPass->earning_usd, 'The first call must score the 100-coin tier.');

        // The room earns enough to cross into the second tier between the two
        // calls — exactly what a real gift mid-session would do.
        DB::table('rooms')->where('id', $roomId)->update(['total_game_coins' => 200_000]);

        $this->openMyStore($host->fresh());

        $secondPass = DB::table('room_target_earnings')->where('room_id', $roomId)->first();
        $this->assertSame(
            5,
            (int) $secondPass->earning_usd,
            'A second my-store call inside the 30s window recomputed the room salary — '
            . 'calculate() is unguarded again. GET /api/bootstrap fires on every '
            . 'app cold start, so this runs on every single hit.'
        );

        $this->assertTrue(Cache::has('cache-data-room-salary-' . $roomId));
    }
}
