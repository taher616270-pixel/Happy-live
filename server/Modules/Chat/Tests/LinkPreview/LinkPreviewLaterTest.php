<?php

namespace Modules\Chat\Tests\LinkPreview;

use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Support\LinkPreview\LinkPreviews;
use Modules\Chat\Support\LinkPreview\PreviewImage;
use Modules\Chat\Support\LinkPreview\PurgeLinkPreviewImages;
use Modules\Chat\Support\LinkPreview\SafeFetcher;
use Modules\Chat\Support\LinkPreview\Target;
use Modules\Chat\Support\LinkPreview\Transport;
use Modules\Chat\Support\LinkPreview\UpdateMessageLinkPreview;
use Modules\Chat\Tests\Support\FakeWeb;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Modules\Chat\Tests\Support\RecordingBroadcaster;
use Tests\TestCase;

/** The send never waits for the network: a known card is written at once, an unknown one comes from a queued job that tells both sides. */
final class LinkPreviewLaterTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private const LINK = 'https://slow.example.com/story';

    private User $sender;

    private User $peer;

    private FakeWeb $web;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $this->openChatSwitches();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $this->web = FakeWeb::install();
        $this->web->page(self::LINK, '<head><meta property="og:title" content="Slow story"></head>');
        $this->sender = User::factory()->create();
        $this->peer = User::factory()->create();
        Sanctum::actingAs($this->sender);
    }

    protected function tearDown(): void
    {
        FakeWeb::uninstall();
        parent::tearDown();
    }

    private function send(string $text, string $key)
    {
        return $this->withHeader('Idempotency-Key', $key)->postJson('/api/Chat-Message', ['user_id' => $this->peer->id, 'message' => $text]);
    }

    private function recordBroadcasts(): \ArrayObject
    {
        return RecordingBroadcaster::install();
    }

    public function test_a_send_with_an_unknown_link_waits_for_no_network_no_query_for_it_and_queues_the_fetch(): void
    {
        Queue::fake();
        // a page that takes four seconds: if the send path ever reached for it, it would show here as time and as an opened address
        app()->instance(SafeFetcher::class, new SafeFetcher(new class implements Transport {
            public int $calls = 0;

            public function get(Target $target, string $accept, array $types, int $maxBytes, float $seconds): ?array
            {
                $this->calls++;
                usleep(4_000_000);

                return null;
            }
        }));
        $this->send('warm up the route', 'later-0')->assertSuccessful();

        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $count = 0;
        $this->send('just words, no address', 'later-1')->assertSuccessful();
        $plain = $count;

        $count = 0;
        $started = microtime(true);
        $response = $this->send('read ' . self::LINK, 'later-2');
        $took = microtime(true) - $started;
        $withLink = $count;

        $response->assertSuccessful()->assertJsonPath('message.link_preview', null);
        $this->assertLessThan(2.0, $took, 'the send did not wait for the page that takes four seconds');
        $this->assertSame($plain, $withLink, 'the link added no query to the send path');
        Queue::assertPushed(UpdateMessageLinkPreview::class, 1);
        $this->assertNull(DB::table('chat_messages')->where('client_key', 'later-2')->value('link_preview'));
    }

    public function test_the_transport_is_never_touched_by_the_send_even_when_the_job_is_queued(): void
    {
        Queue::fake();

        $this->send('read ' . self::LINK, 'later-3')->assertSuccessful();

        $this->assertSame([], $this->web->opened, 'no request went out from the send');
        $this->assertSame(0, $this->web->lookups, 'no address was even resolved');
    }

    public function test_a_known_card_is_written_at_once_and_no_job_is_queued(): void
    {
        $this->getJson('/api/chat/link-preview?url=' . urlencode(self::LINK))->assertJsonPath('preview.title', 'Slow story');
        Queue::fake();
        $opened = count($this->web->opened);

        $this->send('read ' . self::LINK, 'later-4')->assertSuccessful()->assertJsonPath('message.link_preview.title', 'Slow story');

        Queue::assertNothingPushed();
        $this->assertCount($opened, $this->web->opened);
    }

    public function test_a_known_failure_queues_nothing_and_goes_as_plain_text(): void
    {
        Cache::put('chat:link-preview:v1:' . sha1(self::LINK), ['card' => null], 900);
        Queue::fake();

        $this->send('read ' . self::LINK, 'later-5')->assertSuccessful()->assertJsonPath('message.link_preview', null);

        Queue::assertNotPushed(UpdateMessageLinkPreview::class);
    }

    public function test_a_queue_that_is_down_never_fails_the_send(): void
    {
        config(['queue.default' => 'down', 'queue.connections.down' => ['driver' => 'down']]);
        Queue::extend('down', fn () => new class implements \Illuminate\Queue\Connectors\ConnectorInterface {
            public function connect(array $config)
            {
                return new class extends \Illuminate\Queue\SyncQueue {
                    public function push($job, $data = '', $queue = null)
                    {
                        if ($job instanceof UpdateMessageLinkPreview) {
                            throw new \RuntimeException('queue is down');
                        }

                        return parent::push($job, $data, $queue);
                    }
                };
            }
        });

        $this->send('read ' . self::LINK, 'later-6')->assertSuccessful();

        $this->assertSame(1, DB::table('chat_messages')->where('client_key', 'later-6')->count());
    }

    public function test_the_job_writes_the_card_on_the_row_and_tells_both_sides(): void
    {
        Queue::fake();
        $id = (int) $this->send('read ' . self::LINK, 'later-7')->json('message.id');
        $log = $this->recordBroadcasts();

        (new UpdateMessageLinkPreview($id, $this->sender->id))->handle(app(LinkPreviews::class));

        $stored = json_decode(DB::table('chat_messages')->where('id', $id)->value('link_preview'), true);
        $this->assertSame('Slow story', $stored['title']);
        $roomId = (int) DB::table('chat_messages')->where('id', $id)->value('chat_room_id');
        $seq = (int) DB::table('chat_messages')->where('id', $id)->value('server_seq');
        $pair = 'private-encrypted-chat.dm.' . min($this->sender->id, $this->peer->id) . '_' . max($this->sender->id, $this->peer->id);
        $this->assertCount(3, $log, 'the card on the pair channel, and a signal on each of the two user channels');
        $this->assertSame(['link-preview'], array_values(array_unique(array_column($log->getArrayCopy(), 'event'))));
        $onPair = array_values(array_filter($log->getArrayCopy(), fn ($e) => $e['channels'] === [$pair]));
        $this->assertCount(1, $onPair, 'the card rides the encrypted channel of the pair');
        $this->assertSame($id, $onPair[0]['payload']['id']);
        $this->assertSame('Slow story', $onPair[0]['payload']['link_preview']['title']);
        $this->assertSame($roomId, $onPair[0]['payload']['chat_room_id']);
        $signals = array_values(array_filter($log->getArrayCopy(), fn ($e) => $e['channels'] !== [$pair]));
        $this->assertEqualsCanonicalizing(['private-user.' . $this->sender->id, 'private-user.' . $this->peer->id], array_merge(...array_column($signals, 'channels')));
        foreach ($signals as $signal) {
            $this->assertSame(['id' => $id, 'chat_room_id' => $roomId, 'server_seq' => $seq], $signal['payload'], 'the user channel is not encrypted: which message has its card, never the card');
        }

        Sanctum::actingAs($this->peer);
        $message = collect($this->getJson("/api/v1/rooms/{$roomId}/messages")->json('data'))->first(fn ($m) => (int) $m['id'] === $id);
        $this->assertSame('Slow story', $message['link_preview']['title'], 'the other side also gets it from the sync');
    }

    public function test_the_job_finishes_quietly_when_the_message_was_deleted_before_it_ran(): void
    {
        Queue::fake();
        $id = (int) $this->send('read ' . self::LINK, 'later-8')->json('message.id');
        DB::table('chat_messages')->where('id', $id)->delete();
        $log = $this->recordBroadcasts();

        (new UpdateMessageLinkPreview($id, $this->sender->id))->handle(app(LinkPreviews::class));

        $this->assertSame([], $this->web->opened, 'a message that is gone costs no request');
        $this->assertCount(0, $log, 'and tells nobody');
    }

    public function test_the_job_finishes_quietly_when_the_message_was_deleted_for_everyone(): void
    {
        Queue::fake();
        $id = (int) $this->send('read ' . self::LINK, 'later-9')->json('message.id');
        DB::table('chat_messages')->where('id', $id)->update(['user_1_deleted' => now(), 'user_2_deleted' => now()]);
        $log = $this->recordBroadcasts();

        (new UpdateMessageLinkPreview($id, $this->sender->id))->handle(app(LinkPreviews::class));

        $this->assertSame([], $this->web->opened);
        $this->assertCount(0, $log);
        $this->assertNull(DB::table('chat_messages')->where('id', $id)->value('link_preview'));
    }

    public function test_the_job_leaves_a_message_alone_that_was_deleted_while_the_page_was_being_fetched(): void
    {
        Queue::fake();
        $id = (int) $this->send('read ' . self::LINK, 'later-10')->json('message.id');
        $log = $this->recordBroadcasts();
        $web = $this->web;
        // the row goes away in the middle of the fetch
        app()->instance(SafeFetcher::class, new SafeFetcher(new class($web, $id) implements Transport {
            public function __construct(private FakeWeb $web, private int $id)
            {
            }

            public function get(Target $target, string $accept, array $types, int $maxBytes, float $seconds): ?array
            {
                DB::table('chat_messages')->where('id', $this->id)->delete();

                return $this->web->get($target, $accept, $types, $maxBytes, $seconds);
            }
        }));

        (new UpdateMessageLinkPreview($id, $this->sender->id))->handle(app(LinkPreviews::class));

        $this->assertSame(0, DB::table('chat_messages')->where('id', $id)->count());
        $this->assertCount(0, $log, 'nothing is published for a message that is gone');
    }

    public function test_the_job_does_not_write_a_card_for_an_address_the_text_no_longer_has(): void
    {
        Queue::fake();
        $id = (int) $this->send('read ' . self::LINK, 'later-11')->json('message.id');
        DB::table('chat_messages')->where('id', $id)->update(['message' => 'edited, no link now']);
        $log = $this->recordBroadcasts();

        (new UpdateMessageLinkPreview($id, $this->sender->id))->handle(app(LinkPreviews::class));

        $this->assertNull(DB::table('chat_messages')->where('id', $id)->value('link_preview'));
        $this->assertCount(0, $log);
        $this->assertSame([], $this->web->opened);
    }

    public function test_a_page_that_gives_no_card_leaves_the_message_plain_and_publishes_nothing(): void
    {
        Queue::fake();
        $id = (int) $this->send('read https://empty.example.com/x', 'later-12')->json('message.id');
        $log = $this->recordBroadcasts();

        (new UpdateMessageLinkPreview($id, $this->sender->id))->handle(app(LinkPreviews::class));

        $this->assertNull(DB::table('chat_messages')->where('id', $id)->value('link_preview'));
        $this->assertCount(0, $log);
    }

    public function test_an_edit_to_a_new_link_queues_the_fetch_instead_of_opening_the_page(): void
    {
        $this->getJson('/api/chat/link-preview?url=' . urlencode(self::LINK))->assertSuccessful();
        $id = (int) $this->send('read ' . self::LINK, 'later-13')->json('message.id');
        $this->web->page('https://second.example.com/', '<title>Second</title>');
        Queue::fake();
        $opened = count($this->web->opened);

        $this->putJson("/api/Chat-Message/{$id}", ['message_id' => $id, 'message' => 'now https://second.example.com/'])->assertSuccessful();

        $this->assertCount($opened, $this->web->opened, 'the edit did not open the page');
        $this->assertNull(DB::table('chat_messages')->where('id', $id)->value('link_preview'), 'the old card does not stay on the new link');
        Queue::assertPushed(UpdateMessageLinkPreview::class, fn ($job) => true);
    }

    public function test_a_job_that_waited_in_the_queue_opens_nothing_once_the_admin_switched_the_cards_off(): void
    {
        Queue::fake();
        $id = (int) $this->send('read ' . self::LINK, 'later-15')->json('message.id');
        (new \App\Services\SettingsService())->set(\Modules\Chat\Support\LinkPreview\LinkPreviewSettings::KEY, '0');
        $log = $this->recordBroadcasts();

        (new UpdateMessageLinkPreview($id, $this->sender->id))->handle(app(LinkPreviews::class));

        $this->assertSame([], $this->web->opened);
        $this->assertCount(0, $log);
        $this->assertNull(DB::table('chat_messages')->where('id', $id)->value('link_preview'));
    }

    public function test_the_job_carries_no_address_in_its_payload(): void
    {
        $job = new UpdateMessageLinkPreview(5, 7);

        $this->assertStringNotContainsString('http', serialize($job), 'the address is read from the message, so a failed job in the table never holds a link');
    }

    public function test_a_link_that_carries_a_secret_is_never_opened_and_gets_no_card_and_no_job(): void
    {
        Queue::fake();
        foreach (['https://app.example.com/reset?token=abc123', 'https://app.example.com/magic-login/Abc123Def456Ghi789Jkl012Mno', 'https://app.example.com/verify/email'] as $i => $url) {
            $this->web->page($url, '<title>Secret</title>');
            $this->send('open ' . $url, 'later-s' . $i)->assertSuccessful()->assertJsonPath('message.link_preview', null);
            $this->getJson('/api/chat/link-preview?url=' . urlencode($url))->assertSuccessful()->assertJsonPath('preview', null);
        }

        Queue::assertNotPushed(UpdateMessageLinkPreview::class);
        $this->assertSame([], $this->web->opened);
    }

    public function test_a_slug_and_a_video_id_are_not_taken_for_secrets(): void
    {
        $this->assertFalse(\Modules\Chat\Support\LinkPreview\SensitiveUrl::looksLikeSecret('https://news.example.com/2026/11/how-to-cook-rice-in-the-morning-with-spices'));
        $this->assertFalse(\Modules\Chat\Support\LinkPreview\SensitiveUrl::looksLikeSecret('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertFalse(\Modules\Chat\Support\LinkPreview\SensitiveUrl::looksLikeSecret('https://shop.example.com/items?page=2&sort=price'));
        $this->assertTrue(\Modules\Chat\Support\LinkPreview\SensitiveUrl::looksLikeSecret('https://x.example.com/a?access_token=abc'));
        $this->assertTrue(\Modules\Chat\Support\LinkPreview\SensitiveUrl::looksLikeSecret('https://x.example.com/a?X-Amz-Signature=abc'));
        $this->assertTrue(\Modules\Chat\Support\LinkPreview\SensitiveUrl::looksLikeSecret('https://x.example.com/' . str_repeat('ab', 20)));
    }

    public function test_the_composer_gets_a_short_time_and_a_failure_in_that_time_is_not_remembered(): void
    {
        $seen = [];
        app()->instance(SafeFetcher::class, new SafeFetcher(new class($seen) implements Transport {
            public function __construct(public array &$seen)
            {
            }

            public function get(Target $target, string $accept, array $types, int $maxBytes, float $seconds): ?array
            {
                $this->seen[] = $seconds;

                return null;
            }
        }));

        $this->getJson('/api/chat/link-preview?url=' . urlencode(self::LINK))->assertJsonPath('preview', null);

        $this->assertNotEmpty($seen);
        $this->assertLessThanOrEqual(LinkPreviews::QUICK_PAGE_SECONDS, $seen[0], 'the page got the short time, not the four seconds of a send');
        $this->assertSame(false, LinkPreviews::known(self::LINK), 'the short failure was not cached as a known failure');
    }

    public function test_a_mixed_alphabet_name_is_shown_as_punycode_and_an_honest_one_in_its_own_letters(): void
    {
        $this->assertSame('xn--pple-43d.com', LinkPreviews::shownHost('xn--pple-43d.com'), 'a Cyrillic a among Latin letters');
        $this->assertSame(idn_to_ascii('аррӏе.com', 0, INTL_IDNA_VARIANT_UTS46), LinkPreviews::shownHost(idn_to_ascii('аррӏе.com', 0, INTL_IDNA_VARIANT_UTS46)), 'a whole Cyrillic label that copies Latin letters');
        $this->assertSame('مثال.com', LinkPreviews::shownHost(idn_to_ascii('مثال.com', 0, INTL_IDNA_VARIANT_UTS46)), 'an Arabic name is read in Arabic');
        $this->assertSame('example.com', LinkPreviews::shownHost('example.com'));
    }
}
