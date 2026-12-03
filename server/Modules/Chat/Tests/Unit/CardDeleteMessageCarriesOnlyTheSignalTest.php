<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Unit;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Chat\Events\CardDeleteMessage;
use PHPUnit\Framework\TestCase;

final class CardDeleteMessageCarriesOnlyTheSignalTest extends TestCase
{
    public function test_a_whole_room_resource_is_cut_down_to_room_sequence_and_count(): void
    {
        $room = [
            'user_id' => 7,
            'name' => 'Someone',
            'chat_id' => 5,
            'chat_room_id' => 5,
            'server_seq' => 41,
            'unread' => 3,
            'unread_message' => 3,
            'last_message' => ['message' => 'SECRET-WORDS'],
        ];

        $data = (new CardDeleteMessage($room, 9))->broadcastWith();

        $this->assertSame(['chat_room_id' => 5, 'server_seq' => 41, 'unread' => 3], $data);
    }
}
