<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

final class ChatSeparationTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private const ALLOWED = [
        'Chat' => ['Chat'],
        'ChatWorld' => ['ChatWorld', 'Chat', 'Wallet'],
        'ChatGroups' => ['ChatGroups', 'Chat'],
    ];

    public function test_the_unread_badge_of_a_message_is_the_chats_own_list_signal(): void
    {
        $signal = \Modules\Chat\Support\ChatRealtime::listSignal(55, 9, 4, 3);

        $this->assertSame('private-user.55', $signal[0]);
        $this->assertSame('chat-updated', $signal[1]);
        $this->assertSame(['chat_room_id' => 9, 'server_seq' => 4, 'unread' => 3], $signal[2]);
    }
}
