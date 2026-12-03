<?php

namespace Tests\Feature\Queue;

use App\Jobs\SendPanelPasswordResetMailJob;
use App\Mail\PanelPasswordResetMail;
use App\Services\Mail\RuntimeMailer;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class PanelPasswordResetMailJobTest extends TestCase
{
    private const TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    private function job(): SendPanelPasswordResetMailJob
    {
        return new SendPanelPasswordResetMailJob('who@example.test', 'https://panel.example.test/admin/password/reset/' . self::TOKEN, 20, 'ar');
    }

    public function test_the_queued_payload_does_not_hold_the_token_or_the_address(): void
    {
        $this->assertInstanceOf(ShouldBeEncrypted::class, $this->job());
        $queue = new class extends SyncQueue {
            public function payloadOf(object $job): string
            {
                return $this->createPayload($job, 'notification');
            }
        };
        $queue->setContainer($this->app);

        $payload = $queue->payloadOf($this->job());

        $this->assertStringNotContainsString(self::TOKEN, $payload);
        $this->assertStringNotContainsString('who@example.test', $payload);
        $this->assertStringNotContainsString(self::TOKEN, serialize(json_decode($payload, true)));
        $this->assertSame(SendPanelPasswordResetMailJob::class, json_decode($payload, true)['displayName']);
    }

    public function test_handle_sends_the_mail_to_the_address_in_the_language_asked(): void
    {
        Mail::fake();

        $this->job()->handle($this->app->make(RuntimeMailer::class));

        Mail::assertSent(PanelPasswordResetMail::class, fn (PanelPasswordResetMail $m) => $m->locale === 'ar'
            && $m->link === 'https://panel.example.test/admin/password/reset/' . self::TOKEN && $m->minutes === 20 && $m->hasTo('who@example.test'));
    }

    public function test_a_failed_send_is_logged_without_the_link_or_the_server_message_and_does_not_throw(): void
    {
        $failing = \Mockery::mock(RuntimeMailer::class);
        $failing->shouldReceive('send')->andThrow(new \RuntimeException('550 rejected https://panel.example.test/admin/password/reset/' . self::TOKEN));
        $logged = [];
        Log::shouldReceive('error')->once()->andReturnUsing(function (string $m, array $ctx = []) use (&$logged) {
            $logged = [$m, $ctx];
        });

        $this->job()->handle($failing);

        $this->assertSame('panel password reset mail not sent', $logged[0]);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($logged));
        $this->assertSame(\RuntimeException::class, $logged[1]['error'], 'the class and the code, not what the mail server said');
        $this->assertArrayHasKey('code', $logged[1]);
        $this->assertStringNotContainsString('550 rejected', json_encode($logged));
    }
}
