<?php

namespace Tests\Feature\Notifications;

use App\Helpers\Common;
use App\Models\User;
use App\Support\FcmResponseLog;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * a push FCM rejected left no trace anywhere, so "the grant push did not
 * arrive" could not be told apart from "FCM said UNREGISTERED". Every rejection is now an error line (the level every client's LOG_LEVEL=error keeps) with the
 * HTTP status, FCM error code and message, the recipient id and the token's last 8 chars only.
 */
class FcmFailureIsLoggedTest extends TestCase
{
    use DatabaseTransactions;

    private const TOKEN = 'abcdefghijklmnopqrstuvwxyz-SECRETTAIL';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-660']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
    }

    private function unregisteredBody(): array
    {
        return ['error' => [
            'code' => 404,
            'message' => 'Requested entity was not found.',
            'status' => 'NOT_FOUND',
            'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']],
        ]];
    }

    private function captureErrors(): \ArrayObject
    {
        $seen = new \ArrayObject();
        Log::shouldReceive('error')->andReturnUsing(function ($message, $context = []) use ($seen) {
            $seen->append([$message, $context]);
        });
        Log::shouldReceive('debug')->zeroOrMoreTimes();
        Log::shouldReceive('warning')->zeroOrMoreTimes();

        return $seen;
    }

    public function test_a_4xx_from_fcm_is_logged_with_status_code_recipient_and_masked_token(): void
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => self::TOKEN]);
        Http::fake(['fcm.googleapis.com/*' => Http::response($this->unregisteredBody(), 404)]);
        $seen = $this->captureErrors();

        Common::send_firebase_notification([self::TOKEN], 'title', 'body');

        $this->assertCount(1, $seen);
        [$message, $ctx] = $seen[0];
        $this->assertSame('FCM send failed', $message);
        $this->assertSame(404, $ctx['status']);
        $this->assertSame('UNREGISTERED', $ctx['error_code']);
        $this->assertSame('NOT_FOUND', $ctx['error_status']);
        $this->assertSame('Requested entity was not found.', $ctx['error_message']);
        $this->assertSame($user->id, $ctx['user_id']);
        $this->assertSame(1, $ctx['tokens']);
        $this->assertSame('...CRETTAIL', $ctx['token']);
        $this->assertStringNotContainsString('abcdefghijkl', json_encode($ctx));
    }

}
