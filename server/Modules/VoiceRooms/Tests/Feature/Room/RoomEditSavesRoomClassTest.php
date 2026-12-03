<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * #1009: rooms/{owner}/edit validated `room_class` against the enabled
 * categories and then wrote `room_type = $request->room_type` (a copy-paste of
 * the block above it), so the main category a user picked never reached the
 * row - 74 edit requests across the five clients in the last 30 days.
 * The {id} of rooms/{id}/edit is the OWNER uid (RoomRepo::findByType).
 */
class RoomEditSavesRoomClassTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'room_categories'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function category(string $name, int $enable = 1): int
    {
        return DB::table('room_categories')->insertGetId([
            'name' => $name, 'enable' => $enable, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function roomOf(User $owner, int $type, int $class): int
    {
        return DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'room_type' => (string) $type, 'room_class' => (string) $class,
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Room', 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_editing_room_class_writes_room_class_and_leaves_room_type_alone(): void
    {
        $owner = User::factory()->create();
        $oldType = $this->category('old type');
        $oldClass = $this->category('old class');
        $newClass = $this->category('new class');
        $roomId = $this->roomOf($owner, $oldType, $oldClass);

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$owner->id}/edit", ['type' => 'audio', 'room_class' => $newClass])
            ->assertOk();

        $row = DB::table('rooms')->where('id', $roomId)->first(['room_type', 'room_class']);
        $this->assertSame((string) $newClass, (string) $row->room_class, 'the main category the owner picked is saved');
        $this->assertSame((string) $oldType, (string) $row->room_type, 'the sub-category is not touched by a class edit');
    }

    public function test_editing_both_saves_each_to_its_own_column(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOf($owner, $this->category('t0'), $this->category('c0'));
        $newType = $this->category('t1');
        $newClass = $this->category('c1');

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$owner->id}/edit", ['type' => 'audio', 'room_type' => $newType, 'room_class' => $newClass])
            ->assertOk();

        $row = DB::table('rooms')->where('id', $roomId)->first(['room_type', 'room_class']);
        $this->assertSame((string) $newType, (string) $row->room_type);
        $this->assertSame((string) $newClass, (string) $row->room_class);
    }

    public function test_a_disabled_or_missing_room_class_is_refused_and_nothing_changes(): void
    {
        $owner = User::factory()->create();
        $oldClass = $this->category('kept');
        $roomId = $this->roomOf($owner, $this->category('t'), $oldClass);
        $disabled = $this->category('off', 0);

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$owner->id}/edit", ['type' => 'audio', 'room_class' => $disabled])->assertStatus(404);
        $this->postJson("api/rooms/{$owner->id}/edit", ['type' => 'audio', 'room_class' => 999999999])->assertStatus(404);

        $this->assertSame((string) $oldClass, (string) DB::table('rooms')->where('id', $roomId)->value('room_class'));
    }
}
