<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Modules\VoiceRooms\Services\EloquentGiftRooms;
use PHPUnit\Framework\TestCase;

/**
 * A gift to a voice room on a server without the charisma add-on: the add-on adds `rooms.charizma_status`, so the reads of the gift send must not
 * name it there (they died on "Unknown column charizma_status"); the room's charisma is simply off.
 */
final class GiftRoomsWithoutCharismaColumnTest extends TestCase
{
    private const LISTS = [
        'id,uid,room_name,room_cover,play_num,hot,room_pass,session,microphone,charizma_status,type,total_diamond,level,level_id',
        'id,uid,play_num,room_pass,session,total_diamond,level,type,level_id,microphone,charizma_status',
    ];

    public function test_without_the_column_no_read_names_it_and_the_rest_of_the_list_is_untouched(): void
    {
        foreach (self::LISTS as $list) {
            $cut = EloquentGiftRooms::columns($list, false);

            $this->assertStringNotContainsString('charizma_status', $cut);
            $this->assertSame(array_values(array_diff(explode(',', $list), ['charizma_status'])), explode(',', $cut));
        }
    }

    public function test_with_the_column_the_list_is_what_the_send_has_always_read(): void
    {
        foreach (self::LISTS as $list) {
            $this->assertSame($list, EloquentGiftRooms::columns($list, true));
        }
    }
}
