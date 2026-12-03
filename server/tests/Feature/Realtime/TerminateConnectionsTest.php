<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Models\User;
use App\Services\RealtimeGate;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Pusher\Pusher;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * RealtimeGate::terminate cuts every socket a user signed in on (Pusher's terminate user connections), and the base calls it where a session
 * ends: a ban (the account, and the other accounts of a banned device), a sign-out and a deleted account.
 */
final class TerminateConnectionsTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            (new SettingsService())->set($row, '');
        }
        config([
            'broadcasting.connections.pusher.key' => 'qa-key', 'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1', 'broadcasting.connections.pusher.cluster' => 'eu',
        ]);
    }

    protected function tearDown(): void
    {
        RealtimeGate::useClient(null);
        Mockery::close();
        parent::tearDown();
    }

    /** a Pusher client that records which users were cut */
    private function recorder(): object
    {
        $recorder = new class {
            /** @var list<string> */
            public array $cut = [];
        };
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('terminateUserConnections')->andReturnUsing(function (string $id) use ($recorder) {
            $recorder->cut[] = $id;

            return (object) [];
        });
        RealtimeGate::useClient($client);

        return $recorder;
    }

    private function user(array $extra = []): User
    {
        return $this->appUser(['status' => 1] + $extra);
    }

    public function test_terminate_waits_two_seconds_for_pusher_at_most_while_other_calls_keep_the_usual_timeout(): void
    {
        $this->assertSame(2.0, RealtimeGate::TERMINATE_TIMEOUT);
        $this->assertSame(2.0, (float) RealtimeGate::client(RealtimeGate::TERMINATE_TIMEOUT)->getSettings()['timeout']);
        $this->assertSame(3.0, (float) RealtimeGate::client()->getSettings()['timeout']);
    }

    public function test_it_asks_pusher_to_terminate_that_user_and_says_true(): void
    {
        $recorder = $this->recorder();

        $this->assertTrue(RealtimeGate::terminate(42));

        $this->assertSame(['42'], $recorder->cut);
    }

    public function test_a_failing_call_says_false_without_throwing_and_without_the_message_in_the_log(): void
    {
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('terminateUserConnections')->andThrow(new \RuntimeException('POST https://x?auth_signature=TOPSECRET failed'));
        RealtimeGate::useClient($client);
        $logged = [];
        Log::shouldReceive('error')->andReturnUsing(function ($message, $context = []) use (&$logged) {
            $logged[] = json_encode([$message, $context]);
        });

        $this->assertFalse(RealtimeGate::terminate(7));

        $this->assertNotEmpty($logged);
        $this->assertStringNotContainsString('TOPSECRET', implode('', $logged));
    }

    public function test_without_keys_there_is_nothing_to_cut_and_no_call(): void
    {
        config([
            'broadcasting.connections.pusher.key' => '', 'broadcasting.connections.pusher.secret' => '',
            'broadcasting.connections.pusher.app_id' => '', 'broadcasting.connections.pusher.cluster' => '',
        ]);

        $this->assertTrue(RealtimeGate::terminate(5));
    }

    public function test_an_account_ban_cuts_his_sockets(): void
    {
        $recorder = $this->recorder();
        $user = $this->user();
        $other = $this->user();

        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);

        $this->assertContains((string) $user->id, $recorder->cut);
        $this->assertNotContains((string) $other->id, $recorder->cut);
    }

    public function test_a_device_ban_cuts_the_other_accounts_of_that_device_too(): void
    {
        $recorder = $this->recorder();
        $device = 'qa-device-' . uniqid();
        $user = $this->user(['device_token' => $device]);
        $mate = $this->user(['device_token' => $device]);
        $stranger = $this->user(['device_token' => 'qa-other-' . uniqid()]);

        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['device']]);

        $this->assertContains((string) $user->id, $recorder->cut);
        $this->assertContains((string) $mate->id, $recorder->cut);
        $this->assertNotContains((string) $stranger->id, $recorder->cut);
    }

    public function test_a_ban_whose_terminate_failed_is_counted_so_the_sweep_sends_it_again(): void
    {
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('terminateUserConnections')->andThrow(new \RuntimeException('down'));
        RealtimeGate::useClient($client);
        $user = $this->user();
        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);

        $failures = app(\App\Domain\Services\BanEnforcer::class)->sweep($user->refresh(), ['normal'], []);

        $this->assertGreaterThanOrEqual(1, $failures);
    }

    public function test_signing_out_cuts_his_sockets(): void
    {
        $recorder = $this->recorder();
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/auth/logout')->assertOk();

        $this->assertSame([(string) $user->id], $recorder->cut);
    }

    public function test_a_deleted_account_cuts_his_sockets(): void
    {
        $recorder = $this->recorder();
        $user = $this->user();

        $user->delete();

        $this->assertContains((string) $user->id, $recorder->cut);
    }
}
