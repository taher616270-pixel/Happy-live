<?php

namespace Modules\Chat\Tests\Feature;

use App\Support\FeatureCalls;
use Tests\TestCase;

final class ChatDashboardCallIsGoneTest extends TestCase
{
    public function test_the_chat_no_longer_answers_a_dashboard_figures_call_nobody_asks(): void
    {
        $this->assertFalse(FeatureCalls::has('chat.dashboard_stats'), 'the base never asks it, so the chat does not carry it');
        $this->assertFileDoesNotExist(base_path('Modules/Chat/Support/DashboardStats.php'));
    }

    public function test_the_calls_the_chat_does_give_are_still_there(): void
    {
        foreach (['chat.send_card', 'chat.card', 'chat.update_card', 'chat.unread_count'] as $call) {
            $this->assertTrue(FeatureCalls::has($call), $call);
        }
    }
}
