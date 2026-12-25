<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/** The chat reads a shared room through the kind the rooms register: without it the push of the share was the wire itself. */
final class SharedRoomInChatTest extends TestCase
{
    /** What `ShareRoomController` of the app sends. */
    private const WIRE = "share_room:-:Rehearsal room\n:421:Room";

    public function test_the_rooms_register_the_wire_their_app_sends(): void
    {
        $entry = PanelSlots::get('chat.message_types', 'room');

        $this->assertSame([], $entry['rules'] ?? null);
        $this->assertStringStartsWith($entry['share']['prefix'] ?? 'nothing', self::WIRE);
        $this->assertStringEndsWith(':'.($entry['share']['end'] ?? 'nothing'), self::WIRE);
    }

    public function test_the_label_is_translated(): void
    {
        $label = PanelSlots::get('chat.message_types', 'room')['share']['label'] ?? 'no label';

        $this->assertSame('غرفة', __($label, [], 'ar'));
        $this->assertSame('Room', __($label, [], 'en'));
    }
}
