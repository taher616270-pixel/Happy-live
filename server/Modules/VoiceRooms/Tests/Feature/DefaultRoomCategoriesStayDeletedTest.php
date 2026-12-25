<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\VoiceRooms\Database\Seeders\DefaultRoomCategorySeeder;
use Modules\VoiceRooms\Entities\RoomCategory;
use Tests\TestCase;

/** Every update of a server runs the seeders of the features again. */
final class DefaultRoomCategoriesStayDeletedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        RoomCategory::query()->delete();
        (new DefaultRoomCategorySeeder)->run();
    }

    public function test_a_new_server_gets_one_category_with_one_type_in_it(): void
    {
        $general = RoomCategory::query()->whereNull('parent_id')->sole();
        $party = RoomCategory::query()->whereNotNull('parent_id')->sole();

        $this->assertSame(['General', 'Party'], [$general->name_en, $party->name_en]);
        $this->assertSame((int) $general->id, (int) $party->parent_id);
    }

    public function test_a_renamed_or_deleted_one_does_not_come_back_with_an_update(): void
    {
        RoomCategory::query()->whereNull('parent_id')->update(['name_en' => 'Our rooms']);
        RoomCategory::query()->where('name_en', 'Party')->delete();

        (new DefaultRoomCategorySeeder)->run();

        $this->assertSame(['Our rooms'], RoomCategory::query()->pluck('name_en')->all());
    }
}
