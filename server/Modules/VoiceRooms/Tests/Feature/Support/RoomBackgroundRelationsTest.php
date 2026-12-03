<?php

namespace Modules\VoiceRooms\Tests\Feature\Support;

use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Support\RoomBackgroundRelations;
use Tests\TestCase;

/**
 * The list eager-load of a room's own background is the relation by name only: the background comes from the bag through the one store, so no column of the
 * old `request_background_images` table is named here, and without the backgrounds add-on nothing is loaded.
 */
class RoomBackgroundRelationsTest extends TestCase
{
    private array $saved = [];

    private function resolvers(): \ReflectionProperty
    {
        $property = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers');
        $property->setAccessible(true);

        return $property;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->saved = $this->resolvers()->getValue();
    }

    protected function tearDown(): void
    {
        $this->resolvers()->setValue(null, $this->saved);
        parent::tearDown();
    }

    private function install(): void
    {
        Room::resolveRelationUsing('backgroundImage', fn (Room $room) => $room->hasOne(\Modules\VoiceRooms\Entities\Room::class, 'id', 'id'));
    }

    private function uninstall(): void
    {
        $all = $this->resolvers()->getValue();
        unset($all[Room::class]['backgroundImage']);
        $this->resolvers()->setValue(null, $all);
    }

    public function test_with_the_add_on_the_relation_is_named_without_any_column_of_the_old_table(): void
    {
        $this->install();

        $this->assertSame(['backgroundImage'], RoomBackgroundRelations::image());
        $this->assertSame(['backgroundImage'], RoomBackgroundRelations::imageAll());
        $this->assertSame(['room.backgroundImage'], RoomBackgroundRelations::viaRoom());
    }

    public function test_without_the_add_on_nothing_is_loaded(): void
    {
        $this->uninstall();

        $this->assertSame([], RoomBackgroundRelations::image());
        $this->assertSame([], RoomBackgroundRelations::imageAll());
        $this->assertSame([], RoomBackgroundRelations::viaRoom());
    }

    public function test_no_column_of_the_old_requests_table_is_named_in_the_rooms_lists(): void
    {
        $root = base_path('Modules/VoiceRooms');
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! str_ends_with($path, '.php') || str_contains($path, '/Tests/')) {
                continue;
            }
            if (str_contains((string) file_get_contents($path), 'request_background_images.id,owner_room_id')) {
                $hits[] = $path;
            }
        }

        $this->assertSame([], $hits);
    }
}
