<?php

namespace Tests\Feature\Bans;

use App\Events\UserBanChanged;
use App\Listeners\SendBanChangedPush;
use App\Models\User;
use App\Services\Notifications\FcmDataPush;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A ban (or its lifting) reaches the user's device as a high-priority FCM data message, in the foreground and in the background: no realtime
 * server is involved. The app reads `payload` (the same JSON the old realtime event carried) and applies it; the API refusal on the next request
 * stays as the guarantee.
 */
class BanChangedIsAnFcmDataMessageTest extends TestCase
{
    use DatabaseTransactions;

    private const TOKEN = 'qa-ban-device-token';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-ban', 'broadcasting.default' => 'pusher', 'broadcasting.connections.pusher.key' => null, 'broadcasting.connections.pusher.secret' => null]);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
    }

    private function user(?string $token = self::TOKEN): User
    {
        return User::factory()->create(['is_logout' => 0, 'notification_id' => $token]);
    }

    private function payload(): array
    {
        return ['type' => 'account_banned', 'seq' => 1730000000123, 'ban' => ['scope' => 'account', 'reason' => 'سبب بالعربي', 'permanent' => true]];
    }

    public function test_the_event_is_sent_to_the_users_device_as_a_data_message_with_high_priority(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        $user = $this->user();

        event(new UserBanChanged($user->id, $this->payload()));

        Http::assertSent(function (Request $request) {
            $message = $request['message'];

            return $message['token'] === self::TOKEN
                && ! array_key_exists('notification', $message)
                && array_keys($message['data']) === ['data']
                && json_decode($message['data']['data'], true) === ['kind' => 'ban_changed'] + $this->payload()
                && $message['android']['priority'] === 'HIGH'
                && $message['apns']['headers']['apns-priority'] === '5'
                && $message['apns']['payload']['aps']['content-available'] === 1;
        });
    }

    public function test_the_push_is_queued_so_a_slow_fcm_never_holds_the_ban_request(): void
    {
        $this->assertContains(\Illuminate\Contracts\Queue\ShouldQueue::class, class_implements(SendBanChangedPush::class));
        $this->assertNotContains(\Illuminate\Contracts\Broadcasting\ShouldBroadcast::class, class_implements(UserBanChanged::class), 'the event is no longer a realtime broadcast');
        Queue::fake();

        event(new UserBanChanged($this->user()->id, $this->payload()));

        Queue::assertPushed(\Illuminate\Events\CallQueuedListener::class, fn ($job) => $job->class === SendBanChangedPush::class);
    }

    public function test_a_user_with_no_device_token_costs_no_request(): void
    {
        Http::fake();

        event(new UserBanChanged($this->user(null)->id, $this->payload()));

        Http::assertNothingSent();
    }

    public function test_only_the_banned_users_own_device_is_told(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        $this->user('qa-someone-else');
        $banned = $this->user();

        event(new UserBanChanged($banned->id, $this->payload()));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['message']['token'] === self::TOKEN);
    }

    public function test_an_fcm_server_error_is_marked_for_a_retry_and_a_dead_token_is_not(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push([], 503)->push(['error' => ['status' => 'NOT_FOUND']], 404)]);

        $busy = FcmDataPush::send([self::TOKEN], ['kind' => 'ban_changed'], 'qa');
        $gone = FcmDataPush::send([self::TOKEN], ['kind' => 'ban_changed'], 'qa');

        $this->assertTrue($busy['retry']);
        $this->assertSame([], $busy['gone']);
        $this->assertFalse($gone['retry']);
        $this->assertSame([self::TOKEN], $gone['gone']);
    }
    public function test_a_ban_message_is_short_lived_where_the_bell_keeps_a_day(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);

        event(new UserBanChanged($this->user()->id, $this->payload()));

        Http::assertSent(function (Request $request) {
            $message = $request['message'];

            return $message['android']['ttl'] === '600s'
                && $message['webpush']['headers']['TTL'] === '600'
                && abs((int) $message['apns']['headers']['apns-expiration'] - (time() + 600)) < 30;
        });

        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        FcmDataPush::send([self::TOKEN], ['kind' => 'x'], 'qa');
        Http::assertSent(fn (Request $request) => $request['message']['webpush']['headers']['TTL'] === '86400');
    }

}
