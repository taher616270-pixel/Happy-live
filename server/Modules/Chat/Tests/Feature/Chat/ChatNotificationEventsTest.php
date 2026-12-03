<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Services\Notifications\Notifier;
use App\Services\Notifications\NotificationTemplates;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class ChatNotificationEventsTest extends TestCase
{
    use DatabaseTransactions;

    private function plant(string $module, string $slug): void
    {
        $manifest = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
        [$defs, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], $slug);
        $this->assertSame([], $problems);
        $this->assertNotSame([], $defs);
        NotificationTemplates::plant($defs, $slug);
    }

    public function test_the_three_events_are_declared_without_problems_and_render_the_old_text(): void
    {
        $this->plant('Chat', 'chat');
        $this->plant('ChatGroups', 'chat_groups');

        $dm = Notifier::render('chat.message', 'en', ['sender' => 'Mim', 'message' => 'hello']);
        $this->assertSame(['title' => 'Mim', 'body' => 'hello'], $dm);

        $group = Notifier::render('chat_groups.message', 'en', ['group' => 'Friends', 'line' => 'Mim: hello']);
        $this->assertSame(['title' => 'Friends', 'body' => 'Mim: hello'], $group);
    }
}
