<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\LivePk\Jobs\SendPkBattleScoreJob;
use Modules\RoomPk\Jobs\UpdatePkAndSendToZigo;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AfterCommitAwareFakeQueue;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The three money-safety claims that only ever had a test on sendTestGift(),
 * now made of the one room send that is left, with an ordinary sender.
 *
 * No DatabaseTransactions: the afterCommit-deferred pushes under test only run on a REAL top-level commit.
 */
class GiftLogServiceSendGiftMoneyGuardsTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $gifts = [];
    /** @var list<int> */
    private array $rooms = [];
    /** the pks table is the room PK's: only the needs:RoomPk test that armed a PK has rows there to clean */
    private bool $armedARoomPk = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('This ordering only exists on a real DB connection with a transactions manager.');
        }
    }

    protected function tearDown(): void
    {
        DB::table('gift_logs')->whereIn('sender_id', $this->users)->delete();
        if ($this->armedARoomPk) {
            DB::table('pks')->whereIn('room_id', $this->rooms)->delete();
        }
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        // the diamond ledger is the agencies' table: a run without them has none
        if (\Illuminate\Support\Facades\Schema::hasTable('user_diamond_logs')) {
            DB::table('user_diamond_logs')->whereIn('user_id', $this->users)->delete();
        }
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        DB::table('gifts')->whereIn('id', $this->gifts)->delete();
        parent::tearDown();
    }

    private function user(array $attrs = []): User
    {
        $u = User::factory()->create($attrs + ['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function gift(int $price = 500, int $type = 1): Gift
    {
        $g = Gift::factory()->create([
            'name'       => 'QA-SENDGIFT-MONEYGUARD-' . uniqid(),
            'price'      => $price,
            'type'       => $type,
            'vip_level'  => 0,
            'img'        => 'files/gift.png',
            'show_img'   => 'files/gift.svga',
            'image_type' => 'svga',
        ]);
        $this->gifts[] = $g->id;

        return $g;
    }

    private function roomOwnedBy(User $owner): int
    {
        return $this->rooms[] = (int) DB::table('rooms')->insertGetId([
            'numid'                    => (string) random_int(100000, 999999),
            'uid'                      => $owner->id,
            'room_name'                => 'QA-SENDGIFT-MONEYGUARD-ROOM',
            'type'                     => 'audio',
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);
    }

    private function pinSettings(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
    }

    private function sendRequest(int $roomId, Gift $gift, User $sender, array $receivers, int $num = 1): Request
    {
        $request = Request::create('/', 'POST', [
            'place_id' => $roomId,
            'id'      => $gift->id,
            'num'     => $num,
            'toUid'   => implode(',', $receivers),
        ]);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    /**
     * A lucky gift (type 6) must never ride this path: it credits receivers with normal-gift semantics - no
     * draw, no engine cut - far more than the configured lucky cut. Refused before a coin moves.
     */
    public function test_a_lucky_gift_is_refused_and_moves_no_money_at_all(): void
    {
        $this->pinSettings();
        $sender = $this->user(['coin_balance' => 9500]);
        $owner = $this->user();
        $receiver = $this->user([]);
        $luckyGift = $this->gift(500, type: 6);
        $roomId = $this->roomOwnedBy($owner);

        $threw = false;
        try {
            app(GiftLogService::class)->sendGift($this->sendRequest($roomId, $luckyGift, $sender, [$receiver->id]), new UpdateUserWhenSendGift());
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'a lucky gift (type 6) must be refused on the ordinary path.');
        $this->assertSame(9500, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'a refused lucky gift must not move a single coin.');
        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', $sender->id)->count(), 'a refused lucky gift must not write a gift_logs row.');
    }

    /**
     * The PK score dispatched for a gift carries price x number x RECEIVERS - the value on the live PK bar -
     * not one receiver's share.
     */
    #[Group('needs:LivePk')]
    public function test_pk_battle_score_carries_the_full_total_price_across_every_receiver(): void
    {
        $this->pinSettings();
        Cache::flush(); // shouldSpeculativelyRecover()'s per-room throttle must be a fresh miss.

        $fake = new AfterCommitAwareFakeQueue($this->app);
        $this->app->instance('queue', $fake);

        $sender = $this->user(['coin_balance' => 9500]);
        $owner = $this->user();
        $receivers = [$this->user([]), $this->user([])];
        $gift = $this->gift(500);
        $roomId = $this->roomOwnedBy($owner);

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, array_map(fn ($r) => $r->id, $receivers), num: 1),
            new UpdateUserWhenSendGift()
        );

        $fake->assertPushed(SendPkBattleScoreJob::class);
        $pushed = $fake->pushed(SendPkBattleScoreJob::class);
        $this->assertCount(1, $pushed);

        $points = (int) (new \ReflectionProperty(SendPkBattleScoreJob::class, 'points'))->getValue($pushed[0]);
        $this->assertSame(1000, $points, 'price(500) x number(1) x 2 receivers; a single receiver\'s 500 must NOT be what lands on the PK bar.');
    }

    /** A null key scores completely unprotected against queue redelivery - the exact gap the key closed. */
    #[Group('needs:RoomPk')]
    public function test_pk_score_idempotency_key_is_always_a_real_value_never_null(): void
    {
        $this->pinSettings();
        Cache::flush();

        $fake = new AfterCommitAwareFakeQueue($this->app);
        $this->app->instance('queue', $fake);

        $sender = $this->user(['coin_balance' => 9500]);
        $owner = $this->user();
        $receiver = $this->user([]);
        $gift = $this->gift(500);
        $roomId = $this->roomOwnedBy($owner);

        $this->armedARoomPk = true;
        DB::table('pks')->insert(['room_id' => $roomId, 'status' => 1, 'start_at' => now()->subMinute(), 'end_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);

        app(GiftLogService::class)->sendGift($this->sendRequest($roomId, $gift, $sender, [$receiver->id]), new UpdateUserWhenSendGift());

        $fake->assertPushed(UpdatePkAndSendToZigo::class);
        $pushed = $fake->pushed(UpdatePkAndSendToZigo::class);
        $this->assertCount(1, $pushed);

        $key = (new \ReflectionProperty(UpdatePkAndSendToZigo::class, 'idempotencyKey'))->getValue($pushed[0]);
        $this->assertNotNull($key);
        $this->assertNotSame('', $key);
    }
}
