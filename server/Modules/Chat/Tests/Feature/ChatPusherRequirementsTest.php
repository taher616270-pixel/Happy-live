<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

final class ChatPusherRequirementsTest extends TestCase
{
    public function test_the_chat_lists_the_two_pusher_settings_it_needs_with_a_reason_in_both_languages(): void
    {
        $all = PanelSlots::all('third_party.pusher.requirements');

        $this->assertSame('Enable client events', $all['chat_client_events']['setting']);
        $this->assertSame('Enable watchlist events', $all['chat_watchlist_events']['setting']);
        foreach (['chat_client_events', 'chat_watchlist_events'] as $key) {
            $this->assertTrue($all[$key]['enable']);
            foreach (['en', 'ar'] as $lang) {
                $why = trans($all[$key]['why'], [], $lang);
                $this->assertNotSame($all[$key]['why'], $why === $all[$key]['why'] && $lang === 'ar' ? $all[$key]['why'] : '', "{$key} {$lang}");
                $this->assertStringContainsString($all[$key]['setting'], $why);
            }
            $this->assertStringNotContainsString('Without', trans($all[$key]['why'], [], 'ar'), 'the Arabic reason is Arabic');
        }
    }
}
