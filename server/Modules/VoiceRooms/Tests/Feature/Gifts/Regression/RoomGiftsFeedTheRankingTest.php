<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\GiftContext;
use Modules\Gifts\Services\SendGiftService;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Entities\Room;
use Modules\Ranking\Ports\RankingFeed;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;

#[Group('needs:Ranking')]
final class RoomGiftsFeedTheRankingTest extends RegressionTestCase
{
    private function feedSpy(?\Throwable $throw = null): object
    {
        $spy = new class ($throw) implements RankingFeed {
            public array $calls = [];
            public function __construct(private ?\Throwable $t) {}
            private function hit(string $m, array $a): void { $this->calls[] = [$m, $a]; if ($this->t) { throw $this->t; } }
            public function add(string $section, int|string $member, int|float|string $points): void { $this->hit('add', [$section, $member, $points]); }
            public function addBatch(array $bySection): void { $this->hit('addBatch', [$bySection]); }
            public function gamePlayed(int $userId, int $coins): void { $this->hit('gamePlayed', [$userId, $coins]); }
        };
        $this->app->instance(RankingFeed::class, $spy);

        return $spy;
    }

    private function send(): array
    {
        $owner = $this->makeUser();
        $sender = $this->makeUser();
        $r1 = $this->makeUser();
        $gift = Gift::factory()->create(['name' => 'YS-GIFT', 'price' => 100, 'type' => 2]);
        $id = DB::table('rooms')->insertGetId(['numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'YS', 'type' => 'audio', 'created_at' => now(), 'updated_at' => now()]);
        $room = Room::withoutGlobalScopes()->findOrFail($id);
        $uid = (new SendGiftService())->send(RoomGiftContext::room($room), $gift, 2, $sender, new \Illuminate\Database\Eloquent\Collection([$r1]));

        return [$uid, $sender, $r1, DB::table('gift_logs')->where('sender_id', $sender->id)->count()];
    }

    public function test_gift_books_once_and_feed_gets_exactly_one_batch(): void
    {
        $spy = $this->feedSpy();
        [, $sender, $r1, $rows] = $this->send();
        $this->assertSame(1, $rows);
        $this->assertCount(1, $spy->calls, 'exactly one feed call per send');
        $this->assertSame('addBatch', $spy->calls[0][0]);
        $this->assertEquals([$sender->id => 200.0], $spy->calls[0][1][0]['wealth']);
        $this->assertEquals([$r1->id => 200.0], $spy->calls[0][1][0]['charm']);
    }

    public function test_gift_completes_when_the_feed_throws_exception_or_error(): void
    {
        foreach ([new \RuntimeException('redis down'), new \TypeError('bad type')] as $t) {
            $this->feedSpy($t);
            [$uid, , , $rows] = $this->send();
            $this->assertNotEmpty($uid);
            $this->assertSame(1, $rows, get_class($t));
        }
    }

    public function test_gift_completes_with_the_null_feed_and_writes_the_same_rows(): void
    {
        // a feed that scores nothing (the class that did it was removed with the base's own binding)
        $this->app->instance(RankingFeed::class, new class implements RankingFeed {
            public function add(string $section, int|string $member, int|float|string $points): void {}
            public function addBatch(array $bySection): void {}
            public function gamePlayed(int $userId, int $coins): void {}
        });
        [$uid, , , $rows] = $this->send();
        $this->assertNotEmpty($uid);
        $this->assertSame(1, $rows);
    }

}
