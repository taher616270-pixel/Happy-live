<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection;
use Tests\TestCase;

/**
 * A room card draws `avatar.thumbnail`. OptimizeMediaJob writes the small picture as `versions/<name>_thumb.webp`, and the room resources asked for
 * `_thumbnail.webp`: no such file, so every card fell back to the full picture. A cover that went through the job now gives the thumb's link; one
 * the job has not touched (or whose thumb is missing) still gives the original.
 */
final class RoomCardAsksForTheThumbTheJobWritesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['filesystems.default' => 'public', 'rooms.shared_cache_enabled' => false]);
        Cache::flush();
    }

    private function roomWithCover(string $cover): Room
    {
        return Room::create([
            'uid' => User::factory()->create()->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Thumb Room', 'type' => 'audio',
            'room_status' => 1, 'room_pass' => '', 'pin' => 1, 'room_cover' => $cover, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertCardsAskForTheThumb(Room $room): void
    {
        Sanctum::actingAs(User::factory()->create());
        $row = collect($this->getJson('/api/rooms')->assertOk()->json('data'))->firstWhere('id', $room->id);
        $this->assertNotNull($row, 'the room did not come back in the list');
        $this->assertStringEndsWith('rooms/versions/cover1_thumb.webp', $row['avatar']['thumbnail']);
        $this->assertStringEndsWith('rooms/versions/cover1_medium.webp', $row['avatar']['medium']);

        $entered = (new EnterRoomCollection($room, (int) $room->uid))->toArray(Request::create('/'));
        $this->assertStringEndsWith('rooms/versions/cover1_thumb.webp', $entered['avatar']['thumbnail']);
    }

    public function test_a_cover_with_its_versions_in_the_jobs_names_gives_its_thumb_on_the_list_and_on_entering(): void
    {
        $room = $this->roomWithCover('rooms/cover1.webp');
        foreach (['', 'versions/'] as $dir) {
            Storage::disk('public')->put('rooms/' . $dir . ($dir === '' ? 'cover1.webp' : 'cover1_thumb.webp'), 'x');
        }
        Storage::disk('public')->put('rooms/versions/cover1_medium.webp', 'x');

        $this->assertCardsAskForTheThumb($room);
    }

    public function test_the_names_the_job_writes_are_the_ones_the_cards_ask_for(): void
    {
        $job = (string) file_get_contents(base_path('app/Jobs/OptimizeMediaJob.php'));
        $this->assertMatchesRegularExpression("/'thumb'\s*=>\s*150/", $job, 'the job names its small picture thumb');
        foreach (['Modules/VoiceRooms/Http/Resources/Api/V1/RoomResource.php', 'Modules/VoiceRooms/Http/Resources/Api/V1/EnterRoomCollection.php'] as $file) {
            $source = (string) file_get_contents(base_path($file));
            $this->assertStringContainsString("getImageUrl(\$this->room_cover", $source);
            $this->assertStringNotContainsString("'thumbnail')", $source, "{$file}: asks for a version the job never writes");
            $this->assertStringContainsString("'thumb')", $source);
        }
    }

    public function test_a_cover_with_no_thumb_gives_the_original(): void
    {
        $room = $this->roomWithCover('rooms/plain.webp');
        Storage::disk('public')->put('rooms/plain.webp', 'x');

        Sanctum::actingAs(User::factory()->create());
        $row = collect($this->getJson('/api/rooms')->assertOk()->json('data'))->firstWhere('id', $room->id);

        $this->assertStringEndsWith('rooms/plain.webp', $row['avatar']['thumbnail']);
        $this->assertStringNotContainsString('versions', $row['avatar']['thumbnail']);
    }
}
