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
 * rooms/change-mic-mode resolved the room from the caller-supplied owner_id and
 * never asked whether the caller owns it: measured, {"mode":7,"owner_id":<victim>}
 * answered 201 and rewrote the victim's room. Owner only, like change_room_mode
 * and rooms/{id}/edit.
 */
class ChangeMicModeOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'settings'] as $t) {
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

    private function roomOf(User $owner, int $mode = 1, ?string $admins = null): int
    {
        return DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => $mode, 'type' => 'audio', 'room_admin' => $admins,
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Room', 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_stranger_cannot_change_someone_elses_room_mode(): void
    {
        $victim = User::factory()->create();
        $roomId = $this->roomOf($victim);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('api/rooms/change-mic-mode', ['mode' => 7, 'owner_id' => $victim->id])
            ->assertStatus(404);

        $this->assertEquals(1, DB::table('rooms')->where('id', $roomId)->value('mode'));
    }

    public function test_a_room_admin_cannot_change_the_mode_either(): void
    {
        $victim = User::factory()->create();
        $admin = User::factory()->create();
        $roomId = $this->roomOf($victim, 1, (string) $admin->id);

        Sanctum::actingAs($admin);
        $this->postJson('api/rooms/change-mic-mode', ['mode' => 7, 'owner_id' => $victim->id])
            ->assertStatus(404);

        $this->assertEquals(1, DB::table('rooms')->where('id', $roomId)->value('mode'));
    }

    public function test_the_owner_changes_their_own_room_mode(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOf($owner);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/change-mic-mode', ['mode' => 7, 'owner_id' => $owner->id])
            ->assertStatus(201);

        $this->assertEquals(7, DB::table('rooms')->where('id', $roomId)->value('mode'));
    }
}
