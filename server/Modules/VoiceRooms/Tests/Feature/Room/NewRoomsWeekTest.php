<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Support\NewRooms;
use Tests\TestCase;

/**
 * Owner, 2026-11-27: "new rooms" are the rooms created in the last week, in every theme. `GET /api/rooms?filter=last_create` answers that list; the
 * number of days is one setting (`new_room_days`, 7 when empty).
 */
class NewRoomsWeekTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['rooms.shared_cache_enabled' => false]);
    }

    private function room(int $daysOld): Room
    {
        $at = now()->subDays($daysOld);

        return Room::create([
            'uid' => User::factory()->create()->id,
            'numid' => 940000 + (++$this->seq) + random_int(0, 40000) * 10,
            'room_name' => 'QA New ' . $this->seq,
            'type' => 'audio',
            'room_status' => 1,
            'room_pass' => '',
            'pin' => 0,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /** @return list<int> */
    private function newRooms(): array
    {
        Cache::flush();
        Sanctum::actingAs(User::factory()->create());
        $ids = [];
        for ($page = 1; $page <= 30; $page++) {
            $json = $this->getJson('/api/rooms?filter=last_create&page=' . $page)->assertOk()->json();
            foreach ($json['data'] ?? [] as $row) {
                $ids[] = (int) $row['id'];
            }
            if (count($json['data'] ?? []) < 10) {
                break;
            }
        }

        return $ids;
    }

    private function setDays(?string $value): void
    {
        DB::table('configs')->where('name', NewRooms::KEY)->delete();
        if ($value !== null) {
            DB::table('configs')->insert(['name' => NewRooms::KEY, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    public function test_a_room_of_six_days_is_new_and_a_room_of_eight_days_is_not(): void
    {
        $this->setDays(null);
        $six = $this->room(6);
        $eight = $this->room(8);

        $ids = $this->newRooms();

        $this->assertContains($six->id, $ids, 'a room made six days ago is a new room');
        $this->assertNotContains($eight->id, $ids, 'a room made eight days ago is not a new room');
    }

    public function test_the_number_of_days_is_the_panel_setting(): void
    {
        $five = $this->room(5);

        $this->setDays('3');
        $this->assertNotContains($five->id, $this->newRooms(), 'with 3 days a room of five days is out');

        $this->setDays('10');
        $this->assertContains($five->id, $this->newRooms(), 'with 10 days it is in');

        $this->setDays('');
        $this->assertSame(7, NewRooms::days(), 'empty means the default week');
    }

    public function test_a_wrong_value_never_breaks_the_week(): void
    {
        foreach (['0' => 1, '-5' => 1, '999' => 30, 'abc' => 7] as $raw => $expected) {
            $this->setDays((string) $raw);
            $this->assertSame($expected, NewRooms::days(), "the setting {$raw} reads as {$expected}");
        }
    }
}
