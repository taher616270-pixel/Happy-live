<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Admin\Support\HandleActionRegistry;
use Modules\VoiceRooms\Entities\Room;
use App\Models\Language;
use App\Models\User;
use App\Support\FeatureCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\VoiceRooms\Services\UpgradeRoomLevelServices;
use Modules\VoiceRooms\Database\Seeders\RoomLevelsSeeder;
use Modules\VoiceRooms\Entities\RoomLevelTier;
use Modules\VoiceRooms\Http\Controllers\RoomLevelBadgesController;
use Tests\TestCase;

/**
 * The room level is part of the voice rooms: its ladder (level_tiers type 4), its badge list, its cache, its panel permission and
 * the "room reached a level" fact are the rooms' own, and nothing in it reads another feature's ladder.
 */
class RoomLevelOwnedByRoomsTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Badge', 'Levels');
        DB::table('level_tiers')->whereIn('type', [3, 4])->delete();
        FeatureCache::for('rooms')->flush();
    }

    protected function tearDown(): void
    {
        Language::flushRegistry();   // the default language a test set is rolled back with the transaction, the registry cache must follow it
        parent::tearDown();
    }

    private function setDefault(string $code): void
    {
        foreach (['ar', 'en'] as $c) {
            DB::table('languages')->updateOrInsert(['code' => $c], ['name' => $c, 'is_enabled' => 1, 'is_default' => 0, 'deleted_at' => null]);
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    private function nameOfLevel(int $level): ?string
    {
        return DB::table('level_tiers')->where('type', 4)->where('level', $level)->value('name');
    }

    private function translation(int $level, string $code): ?string
    {
        $id = DB::table('level_tiers')->where('type', 4)->where('level', $level)->value('id');

        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.ref_table', 'level_tiers')->where('k.ref_id', $id)->where('k.ref_field', 'name')->where('v.language_code', $code)->value('v.text');
    }

    private function tier(int $type, int $level, int $exp): void
    {
        DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "img/{$type}-{$level}.png"]);
    }

    private function room(int $totalDiamond = 0): Room
    {
        $owner = User::factory()->create();

        return Room::create(['uid' => $owner->id, 'numid' => 'RL-' . uniqid(), 'room_name' => 'RL-' . uniqid(), 'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1, 'total_diamond' => $totalDiamond, 'level' => 0]);
    }

    public function test_the_room_seeder_fills_its_own_types_and_never_touches_an_existing_ladder(): void
    {
        $this->tier(2, 1, 777); // somebody else's ladder is not the rooms' business

        (new RoomLevelsSeeder())->run();

        $this->assertSame(10, DB::table('level_tiers')->where('type', 4)->count());
        $this->assertSame(10000, (int) DB::table('level_tiers')->where('type', 4)->where('level', 1)->value('exp'));
        $this->assertSame(1, DB::table('level_tiers')->where('type', 2)->where('exp', 777)->count());

        $this->assertNotSame('', trim((string) $this->nameOfLevel(1)), 'one name column, filled');
        $this->assertSame(10, DB::table('translation_keys')->where('ref_table', 'level_tiers')->where('ref_field', 'name')->whereIn('ref_id', DB::table('level_tiers')->where('type', 4)->pluck('id'))->count(), 'every seeded name has its translation key');

        DB::table('level_tiers')->where('type', 4)->where('level', 1)->update(['img' => 'edited.png']);
        (new RoomLevelsSeeder())->run();
        $this->assertSame(10, DB::table('level_tiers')->where('type', 4)->count());
        $this->assertSame('edited.png', DB::table('level_tiers')->where('type', 4)->where('level', 1)->value('img'));
    }

    public function test_with_arabic_as_the_default_the_column_is_arabic_and_english_is_the_translation(): void
    {
        $this->setDefault('ar');

        (new RoomLevelsSeeder())->run();

        $this->assertSame('المستوى 1', $this->nameOfLevel(1), 'the column is the default language text');
        $this->assertSame('Level 1', $this->translation(1, 'en'), 'the other language is a translation of it');
        $this->assertNull($this->translation(1, 'ar'), 'the default language has no value of its own: it is the column');
    }

    public function test_with_english_as_the_default_the_column_is_english_and_arabic_is_the_translation(): void
    {
        $this->setDefault('en');

        (new RoomLevelsSeeder())->run();

        $this->assertSame('Level 1', $this->nameOfLevel(1));
        $this->assertSame('المستوى 1', $this->translation(1, 'ar'));
        $this->assertNull($this->translation(1, 'en'));
    }

    public function test_the_ladder_model_sees_only_type_4_and_stamps_type_4(): void
    {
        $this->tier(2, 1, 100);
        $this->tier(4, 1, 100);

        $this->assertSame([4], RoomLevelTier::query()->pluck('type')->unique()->values()->all());

        $made = RoomLevelTier::create(['type' => 2, 'level' => 2, 'exp' => 500]);
        $this->assertSame(4, (int) DB::table('level_tiers')->where('id', $made->id)->value('type'));
    }

    public function test_the_ladder_name_is_one_column_with_its_translation_key(): void
    {
        $made = RoomLevelTier::create(['level' => 1, 'exp' => 100, 'name' => 'Bronze room']);

        $this->assertSame('Bronze room', DB::table('level_tiers')->where('id', $made->id)->value('name'));
        $this->assertSame('Bronze room', DB::table('translation_keys')->where('ref_table', 'level_tiers')->where('ref_id', $made->id)->where('ref_field', 'name')->value('source_text'));
    }

    public function test_the_ladder_must_stay_strictly_ascending(): void
    {
        $this->tier(4, 1, 100);
        $this->tier(4, 3, 300);

        $this->expectException(ValidationException::class);
        RoomLevelTier::create(['level' => 2, 'exp' => 300]);
    }

    public function test_the_badge_list_is_cached_under_the_rooms_and_a_ladder_write_drops_it(): void
    {
        $this->tier(4, 1, 100);
        $this->tier(3, 1, 50);
        $this->tier(2, 1, 60);

        $first = (new RoomLevelBadgesController())->index()->getData(true);
        $this->assertSame([['level' => 1, 'badge' => 'img/4-1.png', 'exp' => 100]], $first['data']['room_level']);
        $this->assertTrue(FeatureCache::for('rooms')->remember(RoomLevelTier::CACHE_KEY, 60, fn () => 'MISS') !== 'MISS', 'the list lives in the rooms cache');

        RoomLevelTier::create(['level' => 2, 'exp' => 200, 'img' => 'img/new.png']);

        $second = (new RoomLevelBadgesController())->index()->getData(true);
        $this->assertCount(2, $second['data']['room_level']);
    }

    public function test_a_ladder_write_tells_whoever_caches_the_shared_table(): void
    {
        Event::fake([RoomLevelTier::CHANGED_EVENT]);

        RoomLevelTier::create(['level' => 1, 'exp' => 100]);

        Event::assertDispatched(RoomLevelTier::CHANGED_EVENT);
    }

    public function test_reaching_a_level_says_so_and_pays_nothing_itself(): void
    {
        $this->tier(4, 1, 1000);
        $this->tier(4, 2, 5000);
        $this->tier(2, 9, 10); // the sender ladder must not answer for a room
        $room = $this->room(900);
        Event::fake(['rooms.level_up']);
        Bus::fake();

        (new UpgradeRoomLevelServices())->sendGift($room, 200); // 1100 -> level 1

        $room->refresh();
        $this->assertSame(1, (int) $room->level);
        $this->assertSame(1, (int) RoomLevelTier::query()->where('id', $room->level_id)->value('level'));
        Event::assertDispatched('rooms.level_up', fn (string $name, array $p) => $p === [(int) $room->id, (int) $room->uid, 1]);
        Bus::assertNotDispatched($this->rewardJob());

        (new UpgradeRoomLevelServices())->sendGift($room, 100); // 1200, still level 1: nothing new to say
        Event::assertDispatchedTimes('rooms.level_up', 1);
    }

    /** the room-interval reward job: where the levels feature keeps it (its own namespace once split, the Public module's before) */
    private function rewardJob(): string
    {
        return \Modules\Levels\Jobs\RewardWinnerLevel::class;
    }

    public function test_with_the_levels_installed_the_level_up_pays_the_room_reward_through_its_listener(): void
    {
        if (! Event::hasListeners('rooms.level_up')) {
            $this->markTestSkipped('no levels listener on rooms.level_up in this tree (RewardRoomLevelWinner lands with the levels split)');
        }
        $this->tier(4, 1, 1000);
        $room = $this->room(900);
        Bus::fake();

        (new UpgradeRoomLevelServices())->sendGift($room, 200);

        Bus::assertDispatched($this->rewardJob(), fn ($job) => $job->queue === 'level_rewards');
    }

    public function test_with_nobody_listening_the_level_up_pays_nothing_and_breaks_nothing(): void
    {
        $this->tier(4, 1, 1000);
        $room = $this->room(900);
        Event::forget('rooms.level_up');
        Bus::fake();

        (new UpgradeRoomLevelServices())->sendGift($room, 200);

        $this->assertSame(1, (int) $room->fresh()->level);
        Bus::assertNothingDispatched();
    }

    public function test_the_room_level_relation_is_the_rooms_ladder(): void
    {
        $this->tier(4, 1, 100);
        $id = DB::table('level_tiers')->where('type', 4)->value('id');
        $room = $this->room();
        $room->update(['level_id' => $id]);

        $this->assertInstanceOf(RoomLevelTier::class, $room->fresh()->roomLevel);
    }

    public function test_the_panel_permission_of_the_room_levels_screen_is_registered_by_the_rooms(): void
    {
        $this->assertSame('rooms', HandleActionRegistry::listedBy('deletePermissions', RoomLevelTier::class));
        $this->assertSame('room-vip', HandleActionRegistry::deletePermissions()[RoomLevelTier::class]);
    }
}
