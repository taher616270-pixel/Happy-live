<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Support\FcmResponseLog;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A token FCM says is dead is forgotten (users.notification_id nulled) so the next push does not pay a call for it; a live
 * token, and a token a user replaced meanwhile, are never touched. Lookups by token have an index.
 */
class FcmDeadTokenIsForgottenTest extends TestCase
{
    use DatabaseTransactions;

    private function settle(array $answers): array
    {
        $client = new Client(['http_errors' => false, 'handler' => HandlerStack::create(new MockHandler(array_values($answers)))]);
        $promises = [];
        foreach (array_keys($answers) as $token) {
            $promises[$token] = $client->postAsync('https://fcm.test/send');
        }

        return FcmResponseLog::settle('test', $promises);
    }

    public function test_a_dead_token_is_nulled_and_a_live_one_stays(): void
    {
        $dead = User::factory()->create(['notification_id' => 'dead-token-aaaaaaaa']);
        $live = User::factory()->create(['notification_id' => 'live-token-bbbbbbbb']);
        $bad = User::factory()->create(['notification_id' => 'bad-token-cccccccc']);
        $busy = User::factory()->create(['notification_id' => 'busy-token-dddddddd']);

        $out = $this->settle([
            'dead-token-aaaaaaaa' => new Response(404, [], json_encode(['error' => ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.']])),
            'live-token-bbbbbbbb' => new Response(200, [], '{}'),
            'bad-token-cccccccc' => new Response(400, [], json_encode(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => 'The registration token is not a valid FCM registration token']])),
            'busy-token-dddddddd' => new Response(429, [], json_encode(['error' => ['status' => 'RESOURCE_EXHAUSTED']])),
        ]);

        $this->assertSame(1, $out['sent']);
        $this->assertEqualsCanonicalizing(['dead-token-aaaaaaaa', 'bad-token-cccccccc'], $out['gone']);

        FcmResponseLog::forgetGone($out['gone']);

        $this->assertNull($dead->fresh()->notification_id);
        $this->assertNull($bad->fresh()->notification_id);
        $this->assertSame('live-token-bbbbbbbb', $live->fresh()->notification_id);
        $this->assertSame('busy-token-dddddddd', $busy->fresh()->notification_id, 'a rate limit says nothing about the token');
    }

    public function test_a_user_who_already_has_a_new_token_keeps_it(): void
    {
        $user = User::factory()->create(['notification_id' => 'fresh-token-eeeeeeee']);

        FcmResponseLog::forgetGone(['old-token-ffffffff', '']);

        $this->assertSame('fresh-token-eeeeeeee', $user->fresh()->notification_id);
    }

    public function test_a_400_that_is_not_about_the_token_is_not_gone(): void
    {
        $this->assertFalse(FcmResponseLog::isGone(400, json_encode(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => 'Invalid JSON payload']])));
        $this->assertFalse(FcmResponseLog::isGone(500, 'not json'));
    }

    public function test_the_token_column_is_indexed(): void
    {
        $this->assertTrue(Schema::hasIndex('users', 'users_notification_id_index'));
    }
}
