<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Services\RoomRankBoard;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The room's rank sheet draws the VIP icon a person wears with the shape of its picture (`vip_aspect`), as the ranking and the identity row do,
 * read from `mall.vip_icons_media` for the whole sheet in one call. Without it the app had a width and no shape, and a long icon was squeezed.
 */
class RoomRankBoardVipAspectTest extends TestCase
{
    /** @var list<int> */
    private array $rooms = [];

    /** @var list<int> */
    private array $users = [];

    /** @var array<int, array{img: string, anim: string, anim_type: string, aspect: ?float}> */
    private array $worn = [];

    /** @var list<list<int>> */
    private array $asked = [];

    private mixed $original = null;

    protected function setUp(): void
    {
        parent::setUp();
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $this->original = $calls->getValue()['mall.vip_icons_media'] ?? null;
        FeatureCalls::register('mall.vip_icons_media', 'mall', function (array $ids): array {
            $this->asked[] = array_values($ids);

            return array_intersect_key($this->worn, array_flip($ids));
        });
    }

    protected function tearDown(): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        if ($this->original !== null) {
            $all['mall.vip_icons_media'] = $this->original;
        } else {
            unset($all['mall.vip_icons_media']);
        }
        $calls->setValue(null, $all);
        Carbon::setTestNow();
        DB::table('gift_logs')->whereIn('room_id', $this->rooms)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        parent::tearDown();
    }

    private function user(): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function wears(User $user, string $img, ?float $aspect): void
    {
        $this->worn[$user->id] = ['img' => $img, 'anim' => '', 'anim_type' => '', 'aspect' => $aspect];
    }

    private function rowOf(array $sheet, User $user): array
    {
        foreach (array_merge($sheet['top'], $sheet['other']) as $row) {
            if ((int) ($row['user_id'] ?? 0) === $user->id) {
                return $row;
            }
        }
        $this->fail("user {$user->id} is not on the sheet");
    }

    public function test_a_row_carries_the_icon_he_wears_and_its_shape_and_a_reader_without_one_carries_none(): void
    {
        $owner = $this->user();
        $this->wears($owner, 'https://cdn.test/long.png', 2.5);
        // wear it before the sheet is built: the sheet reads the ids of its rows and the reader's
        [$o, $a, $b, $sheet] = $this->sheetWith($owner);

        $this->assertSame('https://cdn.test/long.png', $sheet['user']['vip_level_img']);
        $this->assertSame(2.5, $sheet['user']['vip_aspect'], 'the reader\'s own card has the shape');
        foreach ([$a, $b] as $plain) {
            $this->assertNull($this->rowOf($sheet, $plain)['vip_aspect'], 'a person who wears nothing has no shape');
        }
    }

    public function test_the_shape_of_a_senders_icon_reaches_his_row_and_a_placeholder_row_has_the_key(): void
    {
        $owner = $this->user();
        [$o, $a, $b, $sheet] = $this->sheetWith($owner, fn (User $a, User $b) => $this->wears($a, 'https://cdn.test/wide.png', 3.0));

        $row = $this->rowOf($sheet, $a);
        $this->assertSame('https://cdn.test/wide.png', $row['vip_level_img']);
        $this->assertSame(3.0, $row['vip_aspect']);
        $placeholders = array_filter(array_merge($sheet['top'], $sheet['other']), fn ($r) => (int) $r['user_id'] === 0);
        $this->assertNotEmpty($placeholders);
        foreach ($placeholders as $p) {
            $this->assertArrayHasKey('vip_aspect', $p);
            $this->assertNull($p['vip_aspect']);
        }
    }

    public function test_the_whole_sheet_asks_the_store_once(): void
    {
        $owner = $this->user();
        [$o, $a, $b, $sheet] = $this->sheetWith($owner, fn (User $a, User $b) => $this->wears($b, 'https://cdn.test/b.png', 1.2));

        $this->assertCount(1, $this->asked, 'one read for the sheet, not one per row');
        $this->assertEqualsCanonicalizing([$o->id, $a->id, $b->id], $this->asked[0]);
    }

    /** the sheet of a room owned by $owner, after $before wore its icons */
    private function sheetWith(User $owner, ?callable $before = null): array
    {
        $a = $this->user();
        $b = $this->user();
        if ($before) {
            $before($a, $b);
        }
        $id = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999) . random_int(10, 99), 'uid' => $owner->id, 'room_name' => 'QA-ASPECT',
            'room_cover' => 'cover.png', 'type' => 'audio', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->rooms[] = $id;
        Cache::flush();
        Carbon::setTestNow('2026-05-13 12:00:00');
        foreach ([[$a, 50], [$b, 40]] as [$sender, $price]) {
            DB::table('gift_logs')->insert([
                'type' => 2, 'giftId' => 1, 'giftName' => 'Q', 'giftNum' => 1, 'giftPrice' => $price, 'roomowner_id' => 0, 'room_id' => $id,
                'sender_id' => $sender->id, 'receiver_id' => $owner->id, 'is_play' => 2, 'created_at' => '2026-05-13 08:00:00', 'updated_at' => '2026-05-13 08:00:00',
            ]);
        }
        $this->asked = [];

        return [$owner, $a, $b, app(RoomRankBoard::class)->build($owner, $id, 2, 1)];
    }
}
