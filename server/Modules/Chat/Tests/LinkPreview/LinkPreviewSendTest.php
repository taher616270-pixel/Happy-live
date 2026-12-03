<?php

namespace Modules\Chat\Tests\LinkPreview;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Support\LinkPreview\LinkPreviewSettings;
use Modules\Chat\Tests\Support\FakeWeb;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

/** A link in a one-to-one message: the card the server writes, the plain send when there is none, and nothing the client says about a card is believed. */
final class LinkPreviewSendTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private const LINK = 'https://news.example.com/story';

    private User $sender;

    private User $peer;

    private FakeWeb $web;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('public');
        config(['filesystems.default' => 'public', 'queue.default' => 'sync']);
        $this->openChatSwitches();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        DB::table('settings')->where('key', LinkPreviewSettings::KEY)->delete();
        $this->web = FakeWeb::install();
        $this->web->page(self::LINK, '<head><meta property="og:title" content="Big story"><meta property="og:description" content="What happened"></head>');
        $this->sender = User::factory()->create();
        $this->peer = User::factory()->create();
        Sanctum::actingAs($this->sender);
    }

    protected function tearDown(): void
    {
        FakeWeb::uninstall();
        parent::tearDown();
    }

    private function send(array $body, string $key)
    {
        return $this->withHeader('Idempotency-Key', $key)->postJson('/api/Chat-Message', ['user_id' => $this->peer->id] + $body);
    }

    private function stored(string $key): ?array
    {
        $json = DB::table('chat_messages')->where('client_key', $key)->value('link_preview');

        return $json === null ? null : json_decode($json, true);
    }

    /** The composer asks for the card while the person types: the cache is warm when the message is sent, as in WhatsApp. */
    private function warm(string $url = self::LINK): void
    {
        $this->getJson('/api/chat/link-preview?url=' . urlencode($url))->assertSuccessful();
    }

    public function test_a_message_with_a_link_is_sent_with_the_card_the_server_read(): void
    {
        $this->warm();
        $response = $this->send(['message' => 'read this ' . self::LINK . ' now'], 'lp-1');

        $response->assertSuccessful();
        $response->assertJsonPath('message.link_preview.title', 'Big story');
        $response->assertJsonPath('message.link_preview.description', 'What happened');
        $response->assertJsonPath('message.link_preview.domain', 'news.example.com');
        $response->assertJsonPath('message.link_preview.url', self::LINK);
        $this->assertSame('Big story', $this->stored('lp-1')['title'], 'the card is kept on the message row');
        $this->assertSame('read this ' . self::LINK . ' now', DB::table('chat_messages')->where('client_key', 'lp-1')->value('message'), 'the text is untouched');
    }

    public function test_the_other_person_gets_the_same_card_in_the_sync_and_nothing_is_fetched_for_the_reader(): void
    {
        $this->send(['message' => self::LINK], 'lp-2')->assertSuccessful();
        $this->assertNotNull($this->stored('lp-2'), 'the queued job (run in place here) wrote the card');
        $opened = count($this->web->opened);
        $roomId = (int) DB::table('chat_messages')->where('client_key', 'lp-2')->value('chat_room_id');

        Sanctum::actingAs($this->peer);
        $sync = $this->getJson("/api/v1/rooms/{$roomId}/messages")->assertSuccessful();

        $message = collect($sync->json('data'))->first(fn ($m) => ($m['client_key'] ?? null) === 'lp-2');
        $this->assertNotNull($message, 'the sync returned the message');
        $this->assertSame('Big story', $message['link_preview']['title']);
        $this->assertCount($opened, $this->web->opened, 'an old message never makes a request');
    }

    public function test_a_link_with_no_data_is_sent_as_plain_text_and_the_send_succeeds(): void
    {
        $response = $this->send(['message' => 'dead https://gone.example.com/x'], 'lp-3');

        $response->assertSuccessful();
        $response->assertJsonPath('message.link_preview', null);
        $this->assertNull($this->stored('lp-3'));
        $this->assertSame('dead https://gone.example.com/x', DB::table('chat_messages')->where('client_key', 'lp-3')->value('message'));
    }

    public function test_a_fetch_that_blows_up_never_stops_the_send(): void
    {
        app()->instance(\Modules\Chat\Support\LinkPreview\SafeFetcher::class, new \Modules\Chat\Support\LinkPreview\SafeFetcher(new class implements \Modules\Chat\Support\LinkPreview\Transport {
            public function get(\Modules\Chat\Support\LinkPreview\Target $target, string $accept, array $types, int $maxBytes, float $seconds): ?array
            {
                throw new \RuntimeException('connection exploded');
            }
        }));

        $this->send(['message' => self::LINK], 'lp-4')->assertSuccessful()->assertJsonPath('message.link_preview', null);
        $this->getJson('/api/chat/link-preview?url=' . urlencode(self::LINK))->assertSuccessful()->assertJsonPath('preview', null);
        $this->assertSame(1, DB::table('chat_messages')->where('client_key', 'lp-4')->count());
    }

    public function test_a_private_address_is_never_opened_and_the_message_still_goes(): void
    {
        foreach (['http://127.0.0.1/admin', 'http://169.254.169.254/latest/meta-data/', 'http://10.0.0.5/', 'http://localhost:8080/', 'http://[::1]/'] as $i => $url) {
            $this->withHeader('Idempotency-Key', "lp-ssrf-{$i}")->postJson('/api/Chat-Message', ['user_id' => User::factory()->create()->id, 'message' => "look {$url}"])
                ->assertSuccessful()->assertJsonPath('message.link_preview', null);
        }

        $this->assertSame([], $this->web->opened, 'the server opened none of them');
    }

    public function test_when_the_person_cancels_the_card_the_server_fetches_nothing(): void
    {
        $this->send(['message' => self::LINK, 'no_link_preview' => true], 'lp-5')->assertSuccessful()->assertJsonPath('message.link_preview', null);

        $this->assertSame([], $this->web->opened);
        $this->assertNull($this->stored('lp-5'));
    }

    public function test_a_card_the_client_sends_is_ignored_the_server_writes_its_own(): void
    {
        $spoof = ['url' => 'https://evil.example.com/', 'title' => 'Your account is locked', 'description' => 'click', 'image' => 'https://evil.example.com/p.png', 'domain' => 'bank.com'];

        $this->send(['message' => self::LINK, 'link_preview' => $spoof], 'lp-6')->assertSuccessful()->assertJsonPath('message.link_preview', null);
        $this->assertSame('news.example.com', $this->stored('lp-6')['domain']);

        $this->send(['message' => 'plain words only', 'link_preview' => $spoof], 'lp-7')->assertSuccessful()->assertJsonPath('message.link_preview', null);
        $this->assertNull($this->stored('lp-7'), 'a card with no link in the text is not stored');
    }

    public function test_a_text_without_a_link_fetches_nothing(): void
    {
        $this->send(['message' => 'hello there'], 'lp-8')->assertSuccessful()->assertJsonPath('message.link_preview', null);

        $this->assertSame([], $this->web->opened);
    }

    public function test_switched_off_by_the_admin_no_address_is_opened_and_the_link_goes_as_text(): void
    {
        (new SettingsService())->set(LinkPreviewSettings::KEY, '0');

        $this->send(['message' => self::LINK], 'lp-9')->assertSuccessful()->assertJsonPath('message.link_preview', null);

        $this->assertSame([], $this->web->opened);
        $this->getJson('/api/chat/link-preview?url=' . urlencode(self::LINK))->assertSuccessful()->assertJsonPath('preview', null);
        $this->assertSame([], $this->web->opened);
    }

    public function test_a_forward_and_a_media_message_get_no_card(): void
    {
        $source = $this->send(['message' => 'forward me'], 'lp-10')->json('message.id');
        $this->send(['message' => self::LINK, 'forward_of' => $source], 'lp-11')->assertSuccessful();
        $this->send(['message' => self::LINK, 'type' => 'voice'], 'lp-12');

        $this->assertNull($this->stored('lp-11'));
        $this->assertNull($this->stored('lp-12'));
        $this->assertSame([], $this->web->opened);
    }

    public function test_a_retry_with_the_same_key_does_not_fetch_again_and_keeps_the_card(): void
    {
        $this->warm();
        $this->send(['message' => self::LINK], 'lp-13')->assertSuccessful();
        $opened = count($this->web->opened);

        $this->send(['message' => self::LINK], 'lp-13')->assertSuccessful()->assertJsonPath('message.link_preview.title', 'Big story');

        $this->assertCount($opened, $this->web->opened);
    }

    public function test_editing_the_text_moves_the_card_with_the_link(): void
    {
        $this->web->page('https://other.example.com/', '<title>Other site</title>');
        $id = $this->send(['message' => self::LINK], 'lp-14')->json('message.id');

        $this->putJson("/api/Chat-Message/{$id}", ['message_id' => $id, 'message' => 'now ' . self::LINK . ' (same link)'])->assertSuccessful();
        $this->assertSame('Big story', $this->stored('lp-14')['title'], 'the same first link keeps its card');

        $this->putJson("/api/Chat-Message/{$id}", ['message_id' => $id, 'message' => 'changed https://other.example.com/'])->assertSuccessful();
        $this->assertSame('Other site', $this->stored('lp-14')['title']);

        $this->putJson("/api/Chat-Message/{$id}", ['message_id' => $id, 'message' => 'no link now'])->assertSuccessful();
        $this->assertNull($this->stored('lp-14'), 'no link, no card');
    }

    public function test_the_composer_asks_for_the_card_before_sending_and_the_send_then_opens_nothing_new(): void
    {
        $ask = $this->getJson('/api/chat/link-preview?url=' . urlencode(self::LINK))->assertSuccessful();
        $ask->assertJsonPath('preview.title', 'Big story');
        $opened = count($this->web->opened);

        $this->send(['message' => self::LINK], 'lp-15')->assertSuccessful()->assertJsonPath('message.link_preview.title', 'Big story');

        $this->assertCount($opened, $this->web->opened, 'the send used the card the composer already asked for');
    }

    public function test_the_composer_endpoint_refuses_what_is_not_a_web_address_and_answers_null_for_a_private_one(): void
    {
        $this->getJson('/api/chat/link-preview')->assertStatus(422);
        $this->getJson('/api/chat/link-preview?url=' . urlencode('javascript:alert(1)'))->assertSuccessful()->assertJsonPath('preview', null);
        $this->getJson('/api/chat/link-preview?url=' . urlencode('http://169.254.169.254/latest/'))->assertSuccessful()->assertJsonPath('preview', null);
        $this->getJson('/api/chat/link-preview?url=' . urlencode('file:///etc/passwd'))->assertSuccessful()->assertJsonPath('preview', null);
        $this->getJson('/api/chat/link-preview?url=' . urlencode('https://x.example.com/' . str_repeat('a', 2100)))->assertStatus(422);

        $this->assertSame([], $this->web->opened);
    }

    public function test_the_composer_endpoint_needs_a_signed_in_person_and_is_throttled(): void
    {
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'api/chat/link-preview');

        $this->assertNotNull($route);
        $this->assertContains('auth:sanctum', $route->gatherMiddleware());
        $this->assertContains('throttle:30,1', $route->gatherMiddleware());
    }

    public function test_a_markup_title_is_stored_as_plain_text(): void
    {
        $this->web->page('https://xss.example.com/', '<head><meta property="og:title" content="&lt;img src=x onerror=alert(1)&gt;Hi"></head>');

        $this->send(['message' => 'https://xss.example.com/'], 'lp-16')->assertSuccessful();

        $this->assertStringNotContainsString('<', $this->stored('lp-16')['title']);
        $this->assertStringNotContainsString('onerror', $this->stored('lp-16')['title']);
    }

    public function test_an_invitation_link_of_the_app_never_gets_a_card_even_when_its_page_is_known(): void
    {
        $links = [
            'https://appgo.example.com/deeplink?data=channel_5',
            'https://appgo.example.com/deeplink?data=group_abcDEF123',
            'https://appgo.example.com/deeplink/channel_5_tok',
        ];
        foreach ($links as $i => $link) {
            $this->web->page($link, '<head><meta property="og:title" content="App Go - Download App"></head>');
            $this->warm($link);
            $this->send(['message' => 'join us ' . $link], "lp-inv-{$i}")->assertSuccessful()->assertJsonPath('message.link_preview', null);
            $this->assertNull($this->stored("lp-inv-{$i}"));
        }
        $this->getJson('/api/chat/link-preview?url=' . urlencode($links[0]))->assertSuccessful()->assertJsonPath('preview', null);
    }

    public function test_a_card_an_old_message_kept_for_an_invitation_link_is_not_sent_to_the_apps(): void
    {
        $this->send(['message' => 'hello'], 'lp-old')->assertSuccessful();
        DB::table('chat_messages')->where('client_key', 'lp-old')->update([
            'message' => 'join https://appgo.example.com/deeplink?data=channel_5',
            'link_preview' => json_encode(['url' => 'https://appgo.example.com/deeplink?data=channel_5', 'title' => 'App Go - Download App', 'description' => '', 'domain' => 'appgo.example.com']),
        ]);
        $roomId = (int) DB::table('chat_messages')->where('client_key', 'lp-old')->value('chat_room_id');

        $sync = $this->getJson("/api/v1/rooms/{$roomId}/messages")->assertSuccessful();

        $message = collect($sync->json('data'))->first(fn ($m) => ($m['client_key'] ?? null) === 'lp-old');
        $this->assertNotNull($message);
        $this->assertNull($message['link_preview']);
    }
}
