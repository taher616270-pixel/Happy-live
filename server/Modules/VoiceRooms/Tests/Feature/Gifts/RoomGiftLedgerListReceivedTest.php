<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\VoiceRooms\Tests\Support\LegacyGiftReceiveLists;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Modules\Gifts\Services\EloquentGiftLedger;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A9 (#1236): WalletStatisticService reads the gifts a user received, per room type, through the ledger instead of
 * GiftLogRepository::listGiftReceiveLive/Audio (the oracle is kept in tests/Support/LegacyGiftReceiveLists). The ledger's page must be the repository's page: same rows, same `total`,
 * same order, same paging, same window rule, same eager relations.
 */
final class RoomGiftLedgerListReceivedTest extends TestCase
{
    use DatabaseTransactions;

    private EloquentGiftLedger $ledger;
    private User $receiver;
    private User $other;
    private User $s1;
    private User $s2;
    private Gift $gift;
    private int $live;
    private int $audio;

    protected function setUp(): void
    {
        parent::setUp();
        // the test base empties the model extensions: the rooms' relations to the gift ledger row are put back as the provider boots them
        \Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider::registerGiftRelations();
        \App\Support\ModelExtensions::apply('gift_log', GiftLog::class);
        $this->ledger = new EloquentGiftLedger();
        [$this->receiver, $this->other, $this->s1, $this->s2] = User::factory()->count(4)->create()->all();
        $this->gift = Gift::create(['name' => 'lr', 'e_name' => 'lr', 'price' => 10, 'type' => 1]);
        $this->live = $this->room('live');
        $this->audio = $this->room('audio');
    }

    private function room(string $type): int
    {
        return (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999) . random_int(10, 99), 'uid' => $this->s1->id, 'room_name' => 'LR-' . $type,
            'type' => $type, 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(array $o): void
    {
        GiftLog::create($o + [
            'giftId' => $this->gift->id, 'giftName' => 'lr', 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => $this->s1->id, 'receiver_id' => $this->receiver->id,
            'roomowner_id' => 900, 'room_id' => $this->live, 'agency_id' => null, 'app_profit_coins' => 0,
            'created_at' => '2026-03-10 10:00:00', 'updated_at' => '2026-03-10 10:00:00',
        ]);
    }

    private function seedLogs(): void
    {
        $this->log(['giftPrice' => 10, 'created_at' => '2026-03-01 08:00:00']);
        $this->log(['giftPrice' => 20, 'created_at' => '2026-03-05 08:00:00']);
        $this->log(['giftPrice' => 30, 'sender_id' => $this->s2->id, 'created_at' => '2026-03-10 23:59:59']);
        $this->log(['giftPrice' => 40, 'created_at' => '2026-03-20 08:00:00']);
        $this->log(['giftPrice' => 50, 'room_id' => $this->audio, 'created_at' => '2026-03-06 08:00:00']);
        $this->log(['giftPrice' => 60, 'room_id' => $this->audio, 'sender_id' => $this->s2->id, 'created_at' => '2026-03-12 08:00:00']);
        $this->log(['giftPrice' => 70, 'receiver_id' => $this->other->id]);
        $this->log(['giftPrice' => 80, 'room_id' => 999999]);
    }

    /** @return list<array<string, mixed>> */
    private function shape($page): array
    {
        return $page->getCollection()->map(fn ($r) => [
            'sender' => $r->sender_id, 'room' => $r->room_id, 'gift' => $r->giftId, 'at' => (string) $r->created_at, 'total' => (int) $r->total,
            'room_loaded' => $r->relationLoaded('room'), 'sender_loaded' => $r->relationLoaded('sender'), 'gift_loaded' => $r->relationLoaded('gift'),
        ])->all();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function kinds(): array
    {
        return ['live' => ['live', 'live'], 'audio' => ['audio', 'audio']];
    }

    /** @dataProvider kinds */
    public function test_the_page_is_the_repository_page_without_a_window(string $kind, string $repoMethod): void
    {
        $this->seedLogs();

        $old = LegacyGiftReceiveLists::$repoMethod($this->receiver->id, null, null, 2, 1);
        $new = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, null, null, 2, 1, $kind);

        $this->assertSame($this->shape($old), $this->shape($new));
        $this->assertSame($old->total(), $new->total());
        $this->assertSame($old->lastPage(), $new->lastPage());
        $this->assertGreaterThan(0, $new->total());

        $old2 = LegacyGiftReceiveLists::$repoMethod($this->receiver->id, null, null, 2, 2);
        $new2 = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, null, null, 2, 2, $kind);
        $this->assertSame($this->shape($old2), $this->shape($new2));
    }

    /** @dataProvider kinds */
    public function test_the_window_is_the_inclusive_day_range_only_when_both_ends_are_given(string $kind, string $repoMethod): void
    {
        $this->seedLogs();
        $from = Carbon::parse('2026-03-05')->startOfDay();
        $to = Carbon::parse('2026-03-10')->endOfDay();

        $old = LegacyGiftReceiveLists::$repoMethod($this->receiver->id, '2026-03-05', '2026-03-10', 50, 1);
        $new = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, $from, $to, 50, 1, $kind);
        $this->assertSame($this->shape($old), $this->shape($new));

        $open = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, $from, null, 50, 1, $kind);
        $all = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, null, null, 50, 1, $kind);
        $this->assertSame($this->shape($all), $this->shape($open), 'one end alone is no window (the old sites)');
        $this->assertLessThan($all->total(), $new->total());
    }

    public function test_each_kind_sees_only_its_room_type_and_only_the_receiver(): void
    {
        $this->seedLogs();

        $live = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, null, null, 50, 1, 'live');
        $audio = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, null, null, 50, 1, 'audio');

        $this->assertSame(['live' => 100, 'audio' => 110], ['live' => (int) $live->getCollection()->sum('total'), 'audio' => (int) $audio->getCollection()->sum('total')]);
        $this->assertSame([$this->live], $live->getCollection()->pluck('room_id')->unique()->values()->all());
        $this->assertSame([$this->audio], $audio->getCollection()->pluck('room_id')->unique()->values()->all());
    }

    public function test_an_unknown_kind_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::listReceived($this->receiver->id, null, null, 10, 1, 'moment');
    }
}
