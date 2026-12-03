<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;

/**
 * The room fixture writes the rooms' own columns only. It named rooms.charizma_status (the charisma add-on's column), so every test that built
 * a room died with "Unknown column" on an install with the rooms alone.
 */
class RoomFixtureWritesBaseColumnsOnlyTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    public function test_the_room_fixture_inserts_on_an_install_without_the_charisma_column(): void
    {
        if (! Schema::hasTable('rooms')) {
            $this->markTestSkipped('rooms table missing');
        }
        if (Schema::hasColumn('rooms', 'charizma_status')) {
            $this->markTestSkipped('the charisma add-on is installed here: the missing-column case cannot be built');
        }

        $owner = User::factory()->create(['notification_id' => null]);
        $roomId = $this->roomOwnedBy($owner);

        $this->assertSame((int) $owner->id, (int) DB::table('rooms')->where('id', $roomId)->value('uid'));
    }

    public function test_no_fixture_of_the_rooms_names_an_add_on_column(): void
    {
        $dir = dirname(__DIR__, 2);
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir . '/Concerns')) as $file) {
            if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), 'charizma_status')) {
                $hits[] = $file->getFilename();
            }
        }

        $this->assertSame([], $hits, 'a shared room fixture must not write the charisma add-on column');
    }
}
