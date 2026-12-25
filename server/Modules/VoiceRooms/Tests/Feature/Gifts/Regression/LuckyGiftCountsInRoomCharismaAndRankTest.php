<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Tests\Support\FakesLevelsAward;
use Modules\VoiceRooms\Tests\Support\RequiresFeatures;
use Modules\LuckyGifts\Entities\LuckySetting;
use Modules\LuckyGifts\Jobs\FinishLuckyRound;
use Modules\LuckyGifts\Jobs\RecordLuckyGiftHistory;
use Modules\LuckyGifts\Services\Odds\HmacRoller;
use Modules\LuckyGifts\Services\Odds\OddsTable;
use Modules\LuckyGifts\Services\Round\LuckyRoundService;
use Modules\LuckyGifts\Services\Round\LuckyRoundVoice;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCounted;
use Modules\VoiceRooms\Gifts\Services\RoomGiftLedger;
use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Modules\VoiceRooms\Gifts\Support\RoomRank;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * THE REAL LUCKY SEND IN A ROOM, through every job it starts: the round plays (`LuckyRoundService::play`), the job that finishes it runs, the history job it
 * queues runs, and what the room keeps is read at the end. The hosts' share of a lucky gift ("the diamonds") must count in the room's charisma for the
 * receiver and in the room's rank, exactly like the same diamonds of a normal gift.
 *
 * Why this exists: after the one-engine rewrite the finished-round payload no longer carried `receiver_cut_map`, `coins_for_receiver` and `host_percentage`,
 * the three keys the room reads when the round settles, and every test of the room fed the place a payload written by hand WITH them, so nothing noticed:
 * the room's charisma was never credited for a lucky gift.
 */
#[Group('needs:LuckyGifts')]
#[Group('needs:VoiceRooms')]
final class LuckyGiftCountsInRoomCharismaAndRankTest extends TestCase
{
    use DatabaseTransactions;
    use FakesLevelsAward;
    use RequiresFeatures;

    /** a bet of 100 with the hosts' share at 5 percent: the receiver's share is 5 coins */
    private const BET = 100;

    private const HOST_CUT = 5;

    /** @var list<string> */
    private array $seeds = [];

    private User $sender;

    private User $receiver;

    private Room $room;

    private Gift $gift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('LuckyGifts', 'VoiceRooms');
        \App\Models\AppFeature::query()->get()->each->update(['status' => 1]);
        foreach (['f_lucky__rounds', 'f_lucky__pools', 'f_lucky__odds_versions', 'f_lucky__receiver_carry', 'f_lucky__round_tiers', 'gift_logs', 'rooms'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->fail("required table `{$table}` missing in the test DB.");
            }
        }
        if (! Schema::hasColumn('rooms', 'charizma_status')) {
            $this->fail('rooms.charizma_status is missing in the test DB.');
        }
        Cache::flush();
        settings()->set('lucky_gift_coins', 2000);
        foreach (['lucky_app_share' => 100, 'lucky_host_share' => 500, 'lucky_pool_margin' => 500, 'lucky_welcome_enabled' => 0] as $k => $v) {
            LuckySetting::updateOrCreate(['key' => $k], ['value' => (string) $v]);
        }
        DB::table('f_lucky__pools')->updateOrInsert(['pool_key' => 'main'], ['balance' => 5_000_000, 'app_carry_bps' => 0, 'turnover' => 0, 'payout' => 0,
            'app_profit_total' => 0, 'shortfall_total' => 0, 'swept_total' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->seeds = [];
        $this->app->bind(LuckyRoundService::class, fn ($app) => new class($app->make(LuckyRoundVoice::class), fn () => array_shift($this->seeds) ?? HmacRoller::newSeed()) extends LuckyRoundService {
            public function __construct(LuckyRoundVoice $parts, private readonly \Closure $next)
            {
                parent::__construct($parts);
            }

            protected function newSeed(): string
            {
                return ($this->next)();
            }
        });
        Bus::fake([FinishLuckyRound::class, RecordLuckyGiftHistory::class]);

        $this->sender = User::factory()->create(['coin_balance' => 100_000]);
        $owner = User::factory()->create();
        $this->receiver = User::factory()->create([]);
        $this->gift = Gift::factory()->create(['type' => 6, 'price' => self::BET, 'enable' => 1, 'vip_level' => 0]);
        $this->room = Room::query()->create(['uid' => $owner->id, 'numid' => random_int(1000000, 9999999), 'room_name' => 'LUCKY-RANK-' . uniqid(), 'type' => 'audio', 'charizma_status' => 1]);
    }

    private function seedPaying(string $nonce, int $mult): string
    {
        $table = OddsTable::fromShares(100, 500, 500);
        for ($i = 0; $i < 200_000; $i++) {
            $seed = hash('sha256', 'seed-' . $i, true);
            if (HmacRoller::multipliers($table, $seed, $nonce, 1)[0] === $mult) {
                return $seed;
            }
        }
        $this->fail("no seed found for x{$mult}");
    }

    /**
     * One lucky send at the room, then both jobs of the aftermath run for real.
     *
     * @return array{0: array<string,mixed>, 1: list<array<string,mixed>>, 2: list<object>} the payload of the finish job, the charisma credits, the boom counts
     */
    private function luckySendInTheRoom(int $mult = 0): array
    {
        $credits = [];
        $counted = [];
        Event::listen(RoomCharismaCredited::class, function (RoomCharismaCredited $e) use (&$credits): void {
            $credits[] = ['room' => $e->roomId, 'by' => $e->byReceiver];
        });
        Event::listen(RoomGiftCounted::class, function (RoomGiftCounted $e) use (&$counted): void {
            $counted[] = $e;
        });

        $nonce = (string) \Illuminate\Support\Str::uuid();
        $this->seeds[] = $this->seedPaying($nonce, $mult);
        app(LuckyRoundService::class)->play([
            'id' => $this->gift->id, 'owner_id' => $this->room->uid, 'toUid' => (string) $this->receiver->id, 'num' => 1, 'count' => 1,
            'place' => RoomGiftContext::KIND_AUDIO, 'place_id' => $this->room->id, 'nonce' => $nonce,
        ], $this->sender);

        $finish = Bus::dispatched(FinishLuckyRound::class)->last();
        $this->assertNotNull($finish, 'the round hands its aftermath to the finish job');
        $payload = $finish->payload;
        $finish->handle();

        $history = Bus::dispatched(RecordLuckyGiftHistory::class)->last();
        $this->assertNotNull($history, 'the finish job queues the history job');
        $history->handle();

        return [$payload, $credits, $counted];
    }

    public function test_the_finished_round_hands_the_room_what_it_reads_to_credit_the_hosts(): void
    {
        [$payload] = $this->luckySendInTheRoom();

        $this->assertSame([$this->receiver->id => self::HOST_CUT], $payload['receiver_cut_map'], 'each receiver and the coins of the hosts\' share he got');
        $this->assertSame(self::HOST_CUT, $payload['coins_for_receiver']);
        $this->assertEqualsWithDelta(self::HOST_CUT / self::BET, $payload['host_percentage'], 0.00001);
    }

    public function test_a_lucky_gift_adds_the_hosts_share_to_the_receivers_charisma_in_the_room(): void
    {
        [, $credits] = $this->luckySendInTheRoom();

        $this->assertCount(1, $credits, 'one credit for the one send');
        $this->assertSame($this->room->id, $credits[0]['room']);
        $this->assertSame([$this->receiver->id => self::HOST_CUT], $credits[0]['by'], 'the receiver earns the hosts\' share in the room\'s charisma');
    }

    public function test_a_lucky_gift_in_a_room_whose_charisma_is_off_credits_none(): void
    {
        $this->room->update(['charizma_status' => 0]);

        [, $credits] = $this->luckySendInTheRoom();

        $this->assertSame([], $credits, 'the room\'s own switch still decides');
    }

    public function test_a_lucky_gift_adds_the_hosts_share_to_the_rooms_rank_and_the_ledger_agrees(): void
    {
        $before = RoomRank::value($this->room->id);
        $this->assertSame(0, $before);

        $this->luckySendInTheRoom();

        $row = DB::table('gift_logs')->where('room_id', $this->room->id)->where('receiver_id', $this->receiver->id)->first();
        $this->assertNotNull($row, 'the history job writes the supporter row at the room');
        $this->assertEquals(self::HOST_CUT, $row->giftPrice, 'the row carries the hosts\' share as its price');
        $this->assertSame(self::HOST_CUT, RoomRank::value($this->room->id), 'the room rank counts the hosts\' share of the lucky gift');
        [$from, $to] = RoomRank::window();
        $this->assertEquals(self::HOST_CUT, RoomGiftLedger::roomTotal($this->room->id, $from, $to), 'and it is what the ledger sums, the figure the monthly tab shows');
    }

    public function test_the_rank_counts_the_share_of_a_winning_round_too_and_again_for_the_next_send(): void
    {
        $this->luckySendInTheRoom(2);
        $this->luckySendInTheRoom(0);

        $this->assertSame(self::HOST_CUT * 2, RoomRank::value($this->room->id));
    }

    public function test_the_boom_count_is_the_whole_coins_the_round_paid_not_a_truncated_product(): void
    {
        // 100 * 0.29 is 28.999999999999996: truncated it is 28, the round paid 29
        $counted = [];
        Event::listen(RoomGiftCounted::class, function (RoomGiftCounted $e) use (&$counted): void {
            $counted[] = $e;
        });

        (new \Modules\VoiceRooms\Gifts\Lucky\RoomLuckyPlace(\Modules\VoiceRooms\Gifts\Support\GiftRooms::KIND_ROOM))->settled(new \Modules\LuckyGifts\Support\LuckySettled(
            RoomGiftContext::KIND_AUDIO, $this->room->id, $this->sender->id, [$this->receiver->id],
            ['total_price' => 100, 'host_percentage' => 0.29, 'coins_for_receiver' => 29, 'receiver_cut_map' => [$this->receiver->id => 29], 'place_snapshot' => ['type' => 'audio', 'table' => 'rooms', 'charisma' => false]],
            'job-' . uniqid()
        ));

        $this->assertCount(1, $counted);
        $this->assertSame(29, (int) $counted[0]->total);
    }

    public function test_the_room_boom_count_of_a_lucky_gift_is_the_hosts_share(): void
    {
        [, , $counted] = $this->luckySendInTheRoom();

        $this->assertCount(1, $counted);
        $this->assertEquals(self::HOST_CUT, $counted[0]->total, 'the room\'s daily total counts the hosts\' share, not zero');
    }
}
