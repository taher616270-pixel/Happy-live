<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\Gifts\Tests\Feature\UpdateUserWhenSendGiftAfterCommitOrderingTest;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\LivePk\Jobs\SendPkBattleScoreJob;
use Modules\Family\Jobs\UpdateFamilyLevelJob;
use Modules\RoomPk\Jobs\UpdatePkAndSendToZigo;
use Modules\VoiceRooms\Jobs\UpdateRoomCoinsJob;
use Modules\VoiceRooms\Jobs\UpdateRoomLevelJob;
use Modules\Gifts\Entities\Gift;
use Modules\LivePk\Entities\PkBattle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\AfterCommitAwareFakeQueue;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * GiftLogService::send() registers
 * NINE afterCommit callbacks on the same list — DatabaseTransactionsManager
 * ::addCallback(), executed by DatabaseTransactionRecord::executeCallbacks()
 * with a bare foreach and no try/catch (vendor/laravel/framework/src/
 * Illuminate/Database/DatabaseTransactionRecord.php:66-71) — and five of them
 * (UpdatePkAndSendToZigo, SendPkBattleScoreJob, UpdateFamilyLevelJob,
 * UpdateRoomCoinsJob, UpdateRoomLevelJob) dispatched raw. One of those five
 * throwing (a Redis blip on the queue push) used to skip every callback
 * registered after it AND escape DB::transaction() itself — the charge had
 * already committed, so the user got a 500 for a gift that was actually
 * taken. Each is now behind App\Support\AfterCommit::guarded().
 *
 * No DatabaseTransactions/RefreshDatabase here on purpose, matching
 * UpdateUserWhenSendGiftAfterCommitOrderingTest: the callback list under test
 * only runs on a REAL top-level commit.
 */
class GiftLogServiceAfterCommitGuardsTest extends TestCase
{
    use CleansCommittedGiftRows;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('This ordering only exists on a real DB connection with a transactions manager.');
        }
    }

    private function gift(int $price = 500): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-AFTERCOMMIT-GIFT-' . uniqid(),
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
            'room_name'                => 'QA-AFTERCOMMIT-ROOM',
            'type'                     => 'audio',
            'created_at'               => now(),
            'updated_at'               => now(),
            // the room target add-on adds this column: a server without it has none to plant
        ] + (\App\Support\SchemaProbe::hasColumn('rooms', 'target_lifetime_diamonds') ? ['target_lifetime_diamonds' => 0] : []));
    }

    private function pinSettings(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        // High enough that the expensive-gift banner branch (its own
        // try/catch, unrelated to this guard) never fires and adds noise.
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
    }

    /**
     * Arms every one of the five raw-dispatch branches at once:
     *  - a live `pks` row => UpdatePkAndSendToZigo
     *  - an active PkBattle for the room => SendPkBattleScoreJob
     *  - UpdateFamilyLevelJob and UpdateRoomCoinsJob dispatch unconditionally
     *    (mode defaults to 0, never '1'/'2')
     *  - room type 'audio' => UpdateRoomLevelJob
     */
    private function armAllFiveBranches(int $roomId, User $receiver): void
    {
        // each branch is armed where its feature is installed: the rooms' own two jobs (room coins, room level) are asked of every server
        if (\Illuminate\Support\Facades\Schema::hasTable('pks')) {
            DB::table('pks')->insert([
                'room_id'    => $roomId,
                'status'     => 1,
                'start_at'   => now()->subMinute(),
                'end_at'     => now()->addHour(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (class_exists(PkBattle::class)) {
            PkBattle::query()->create([
                'battle_id'  => 'qa-aftercommit-' . uniqid(),
                'room_id_a'  => $roomId,
                'room_id_b'  => $this->roomOwnedBy($receiver),
                'status'     => 'active',
                'started_at' => now(),
            ]);
        }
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

    /**
     * @return array{0: User, 1: User, 2: Gift, 3: int} sender, receiver, gift, roomId
     */
    private function scenario(): array
    {
        $this->pinSettings();

        $owner    = User::factory()->create();
        $sender   = User::factory()->create(['coin_balance' => 9500]);
        $receiver = User::factory()->create([]);
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        $this->armAllFiveBranches($roomId, $receiver);

        return [$sender, $receiver, $gift, $roomId];
    }

    private function fakeQueueThrowingOn(string $failingJobClass): AfterCommitAwareFakeQueue
    {
        $fake = new AfterCommitAwareFakeQueue($this->app, function ($job) use ($failingJobClass) {
            if ($job instanceof $failingJobClass) {
                throw new \Exception('Simulated Predis\Connection\ConnectionException: Redis unavailable');
            }
        });

        $this->app->instance('queue', $fake);

        return $fake;
    }

    private function assertSendGiftSucceedsDespiteTheFailure(string $failingJobClass): AfterCommitAwareFakeQueue
    {
        Log::spy();

        $fake = $this->fakeQueueThrowingOn($failingJobClass);

        [$sender, $receiver, $gift, $roomId] = $this->scenario();

        $result = app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $this->assertArrayHasKey(
            'frame_id',
            $result,
            'sendGift() must return the normal success payload even though one '
            . 'afterCommit queue push failed — the charge already committed and '
            . 'the caller must never see a 500 for money that was actually taken.'
        );

        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context = []) => is_string($message) && str_contains($message, 'dispatch failed after a committed gift')
                && isset($context['exception'])
                && $context['exception'] instanceof \Throwable
        )->atLeast()->once();

        return $fake;
    }

    #[Group('needs:RoomPk')]
    #[Group('needs:LivePk')]
    #[Group('needs:Family')]
    public function test_updatepkandsendtozigo_failure_does_not_break_the_send(): void
    {
        $fake = $this->assertSendGiftSucceedsDespiteTheFailure(UpdatePkAndSendToZigo::class);

        // Registered strictly after the failing one in GiftLogService::send():
        // it must still have been pushed, not starved by the earlier throw.
        $fake->assertPushed(SendPkBattleScoreJob::class);
        $fake->assertPushed(UpdateFamilyLevelJob::class);
        $fake->assertPushed(UpdateRoomCoinsJob::class);
        $fake->assertPushed(UpdateRoomLevelJob::class);
    }

    #[Group('needs:LivePk')]
    #[Group('needs:Family')]
    public function test_sendpkbattlescorejob_failure_does_not_break_the_send(): void
    {
        $fake = $this->assertSendGiftSucceedsDespiteTheFailure(SendPkBattleScoreJob::class);

        $fake->assertPushed(UpdateFamilyLevelJob::class);
        $fake->assertPushed(UpdateRoomCoinsJob::class);
        $fake->assertPushed(UpdateRoomLevelJob::class);
    }

    #[Group('needs:Family')]
    public function test_updatefamilyleveljob_failure_does_not_break_the_send(): void
    {
        $fake = $this->assertSendGiftSucceedsDespiteTheFailure(UpdateFamilyLevelJob::class);

        $fake->assertPushed(UpdateRoomCoinsJob::class);
        $fake->assertPushed(UpdateRoomLevelJob::class);
    }

    public function test_updateroomcoinsjob_failure_does_not_break_the_send(): void
    {
        $fake = $this->assertSendGiftSucceedsDespiteTheFailure(UpdateRoomCoinsJob::class);

        $fake->assertPushed(UpdateRoomLevelJob::class);
    }

    public function test_updateroomleveljob_failure_does_not_break_the_send(): void
    {
        $this->assertSendGiftSucceedsDespiteTheFailure(UpdateRoomLevelJob::class);
    }

    /**
     * The decisive scenario: the EARLIEST-registered raw
     * dispatch (UpdatePkAndSendToZigo, #1 of 9 on the list) throws, and every
     * one of the four other raw dispatches registered after it — plus the
     * user-facing success payload — must still land.
     */
    #[Group('needs:RoomPk')]
    #[Group('needs:LivePk')]
    #[Group('needs:Family')]
    public function test_an_early_raw_dispatch_failure_never_starves_the_later_callbacks_or_the_user(): void
    {
        Log::spy();

        $fake = $this->fakeQueueThrowingOn(UpdatePkAndSendToZigo::class);

        [$sender, $receiver, $gift, $roomId] = $this->scenario();

        $result = app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $this->assertArrayHasKey('frame_id', $result);
        $this->assertArrayHasKey('room_gift_price', $result);

        $fake->assertPushed(SendPkBattleScoreJob::class);
        $fake->assertPushed(UpdateFamilyLevelJob::class);
        $fake->assertPushed(UpdateRoomCoinsJob::class);
        $fake->assertPushed(UpdateRoomLevelJob::class);

        Log::shouldHaveReceived('error')
            ->withArgs(fn ($message) => $message === 'UpdatePkAndSendToZigo dispatch failed after a committed gift')
            ->once();
    }
}
