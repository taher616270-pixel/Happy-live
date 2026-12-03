<?php

namespace Modules\Chat\Tests\Feature\Chat;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The chat has no mode without Pusher: with the keys missing every chat call stops with a loud, coded refusal (no fallback, no
 * polling); with the keys it works. The panel shows the same fact as a warning with a link to the Pusher settings.
 */
final class ChatNeedsPusherTest extends TestCase
{
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->openChatSwitches();
    }

    private function withoutKeys(): void
    {
        config([
            'broadcasting.connections.pusher.key' => '',
            'broadcasting.connections.pusher.secret' => '',
            'broadcasting.connections.pusher.app_id' => '',
            'broadcasting.connections.pusher.cluster' => '',
        ]);
        DB::table('settings')->whereIn('key', \App\Services\RealtimeGate::KEYS)->delete();
        Cache::flush();
    }

    public function test_without_the_keys_every_chat_call_is_refused_with_a_code(): void
    {
        $me = $this->appUser(['status' => 1]);
        Sanctum::actingAs($me);
        $this->withoutKeys();

        foreach (['getJson' => ['/api/v1/sync/rooms', '/api/user-status/' . $me->id], 'postJson' => ['/api/Chat-Message', '/api/Chat-room/ensure']] as $verb => $urls) {
            foreach ($urls as $url) {
                $this->{$verb}($url, [])->assertStatus(503)->assertJsonPath('code', 'chat_needs_pusher');
            }
        }
    }

    public function test_with_the_keys_the_chat_answers(): void
    {
        $me = $this->appUser(['status' => 1]);
        Sanctum::actingAs($me);

        $this->getJson('/api/v1/sync/rooms')->assertOk();
    }

    public function test_the_panel_warns_and_links_to_the_pusher_settings_only_without_the_keys(): void
    {
        $this->withoutKeys();
        $warning = view('chat::partials.needs_pusher')->render();

        $this->assertStringContainsString('The chat feature needs Pusher', $warning);
        $this->assertStringContainsString('third-party-settings?svc=tpPusher', $warning);
        $this->assertMatchesRegularExpression('/<a [^>]*href="[^"]*third-party-settings\?svc=tpPusher"[^>]*class="[^"]*pnl-btn/', $warning, 'the way out is a button, not a bare link');

        $this->giveTheChatItsPusherKeys();
        $this->assertSame('', trim(view('chat::partials.needs_pusher')->render()));
    }
}
