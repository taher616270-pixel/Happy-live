<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Family\Jobs\UpdateFamilyLevelJob;
use Modules\VoiceRooms\Jobs\UpdateRoomCoinsJob;
use Modules\VoiceRooms\Jobs\UpdateRoomLevelJob;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\RoomBoom\Entities\RoomBoomLevel;
use Modules\RoomBoom\Jobs\EndBoomPusherJob;
use Modules\RoomBoom\Jobs\NewRoomBoomRewardJob;
use Tests\Support\AfterCommitAwareFakeQueue;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;

/**
 * HIGH-1 (adversarial review, 2026-09-24): with room_boom ON — the
 * PRODUCTION DEFAULT — NewRoomBoomGiftService::sendGift() opens its own
 * DB::transaction() NESTED inside GiftLogService::sendGift()'s money
 * transaction, and used to dispatch NewRoomBoomRewardJob / EndBoomPusherJob
 * raw. Laravel stages a nested transaction's afterCommit callbacks ahead of
 * the root transaction's own (measured on Laravel 10.50.3), so these two
 * raw dispatches were #1 and #2 on DatabaseTransactionsManager's callback
 * list — ahead of every one of GiftLogService's own guarded callbacks
 * (UpdateFamilyLevelJob, UpdateRoomCoinsJob, UpdateRoomLevelJob, the in-room
 * gift frame). DatabaseTransactionRecord::executeCallbacks() runs that list
 * with a bare foreach and no try/catch, so one queue-push failure here used
 * to starve every one of them and escape DB::transaction() as a 500 on a
 * gift that had already been paid for.
 *
 * GiftLogServiceAfterCommitGuardsTest deliberately pins room_boom => 0 and
 * never exercises this path — this test is the room_boom => 1 counterpart
 * the reviewer required.
 *
 * No DatabaseTransactions/RefreshDatabase on purpose, matching the sibling
 * test: the callback list under test only runs on a REAL top-level commit.
 */
class RoomBoomAfterCommitGuardTest extends TestCase
{
    use CleansCommittedGiftRows;

    private ?int $levelId = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This ordering only exists on a real DB connection with a transactions manager.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->levelId !== null) {
            DB::table('room_boom_levels')->where('id', $this->levelId)->delete();
            Cache::forget('room_boom_levels');
        }

        parent::tearDown();
    }

    private function gift(int $price = 500): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-ROOMBOOM-GIFT-' . uniqid(),
            'price'      => $price,
            'type'       => 1,
            'vip_level'  => 0,
            'img'        => 'files/gift.png',
            'show_img'   => 'files/gift.svga',
            'image_type' => 'svga',
        ]);
    }

    private function roomOwnedBy(User $owner): int
    {
        return DB::table('rooms')->insertGetId([
            'numid'                    => (string) random_int(100000, 999999),
            'uid'                      => $owner->id,
            'room_name'                => 'QA-ROOMBOOM-ROOM',
            'type'                     => 'audio',
            'target_lifetime_diamonds' => 0,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);
    }

    /**
     * room_boom => '1' is the mandated mutation — the production default,
     * left untested by the sibling suite.
     */
    private function pinSettings(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '1']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
        Cache::forget('all_settings');
    }

    /**
     * target=1 guarantees the very first gift (price 500) both opens AND
     * completes this level in the same call — the exact shape that reaches
     * checkAndEndBoom() and dispatches NewRoomBoomRewardJob + EndBoomPusherJob.
     */
    private function armRoomBoomLevel(): void
    {
        $this->levelId = RoomBoomLevel::create([
            'level'      => 1,
            'min_target' => 0,
            'target'     => 1,
        ])->id;

        Cache::forget('room_boom_levels');
    }

    private function sendRequest(int $roomId, Gift $gift, User $sender, array $receivers): Request
    {
        $request = Request::create('/', 'POST', [
            'place_id' => $roomId,
            'id'      => $gift->id,
            'num'     => 1,
            'toUid'   => implode(',', $receivers),
        ]);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    public function test_room_boom_reward_job_failure_never_starves_the_end_boom_pusher_or_the_rest_of_the_send(): void
    {
        Log::spy();

        $fake = new AfterCommitAwareFakeQueue($this->app, function ($job) {
            if ($job instanceof NewRoomBoomRewardJob) {
                throw new \Exception('Simulated Predis\Connection\ConnectionException: Redis unavailable');
            }
        });
        $this->app->instance('queue', $fake);

        $this->pinSettings();
        $this->armRoomBoomLevel();

        $owner    = User::factory()->create();
        $sender   = User::factory()->create(['coin_balance' => 9500]);
        $receiver = User::factory()->create(['agency_id' => 0]);
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        $result = app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $this->assertArrayHasKey(
            'frame_id',
            $result,
            'sendGift() must return the normal success payload even though the '
            . 'room-boom reward job push failed — the charge already committed '
            . 'and the caller must never see a 500 for money that was actually taken.'
        );

        // Registered strictly after the failing job, in the SAME nested
        // RoomBoom transaction: must not be starved by the earlier throw.
        $fake->assertPushed(EndBoomPusherJob::class);

        // Registered on the OUTER (root) transaction, staged AFTER the
        // nested RoomBoom transaction's callbacks on the same connection's
        // callback list: pre-fix, the unguarded throw inside the nested
        // transaction aborted DatabaseTransactionRecord::executeCallbacks()'s
        // loop entirely, starving these too.
        $fake->assertPushed(UpdateFamilyLevelJob::class);
        $fake->assertPushed(UpdateRoomCoinsJob::class);
        $fake->assertPushed(UpdateRoomLevelJob::class);

        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context) => $message === 'NewRoomBoomRewardJob dispatch failed after a committed room boom'
                && isset($context['exception'])
                && $context['exception'] instanceof \Throwable
        )->once();
    }

    public function test_end_boom_pusher_job_failure_never_starves_the_rest_of_the_send(): void
    {
        Log::spy();

        $fake = new AfterCommitAwareFakeQueue($this->app, function ($job) {
            if ($job instanceof EndBoomPusherJob) {
                throw new \Exception('Simulated Predis\Connection\ConnectionException: Redis unavailable');
            }
        });
        $this->app->instance('queue', $fake);

        $this->pinSettings();
        $this->armRoomBoomLevel();

        $owner    = User::factory()->create();
        $sender   = User::factory()->create(['coin_balance' => 9500]);
        $receiver = User::factory()->create(['agency_id' => 0]);
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        $result = app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $this->assertArrayHasKey('frame_id', $result);

        $fake->assertPushed(NewRoomBoomRewardJob::class);
        $fake->assertPushed(UpdateFamilyLevelJob::class);
        $fake->assertPushed(UpdateRoomCoinsJob::class);
        $fake->assertPushed(UpdateRoomLevelJob::class);

        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context) => $message === 'EndBoomPusherJob dispatch failed after a committed room boom'
                && isset($context['exception'])
        )->once();
    }
}
