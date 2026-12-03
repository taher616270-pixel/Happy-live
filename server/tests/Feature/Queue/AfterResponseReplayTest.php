<?php

namespace Tests\Feature\Queue;

use App\Contracts\PushProvider;
use App\Helpers\CustomNotification;
use App\Jobs\SendPanelPasswordResetMailJob;
use App\Jobs\SendPushToTokenJob;
use App\Models\User;
use App\Services\Notifications\PushProviders;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * dispatch(closure)->afterResponse() registers a callback on the application; a long-lived app (Octane) never drops it, so every later
 * request runs every earlier one again (a push or a reset mail repeated, the message arriving late). The three base places that used it
 * now queue a job: the application keeps nothing, and two requests in one app do the work twice, not three times.
 */
final class AfterResponseReplayTest extends TestCase
{
    use DatabaseTransactions;

    /** a closure is serialized by dispatch(), so the runs are counted outside it */
    public static int $ran = 0;

    public function test_the_mechanism_a_callback_registered_by_request_one_runs_again_in_request_two(): void
    {
        self::$ran = 0;
        dispatch(function () {
            AfterResponseReplayTest::$ran++;
        })->afterResponse();
        $this->app->terminate();
        $this->assertSame(1, self::$ran);

        dispatch(function () {
        })->afterResponse();
        $this->app->terminate();

        $this->assertSame(2, self::$ran, 'the long-lived app replayed request one at the end of request two');
    }

    public function test_a_translated_push_is_sent_once_per_call_across_requests_and_leaves_nothing_on_the_app(): void
    {
        $sent = [];
        $this->fakeProvider($sent);
        $user = User::factory()->create(['notification_id' => 'tok-1', 'is_logout' => 0]);
        $notify = new CustomNotification();

        $notify->sendTranslated($user, 'auth.failed', 'auth.failed', []);
        $this->app->terminate();
        $notify->sendTranslated($user, 'auth.failed', 'auth.failed', []);
        $this->app->terminate();

        $this->assertCount(2, $sent, 'one push per call, none replayed');
        $this->assertSame([], $this->afterResponseCallbacks());
    }

    public function test_the_push_goes_to_the_notification_queue_not_the_request(): void
    {
        Bus::fake();
        $user = User::factory()->create(['notification_id' => 'tok-1', 'is_logout' => 0]);
        $notify = new CustomNotification();

        $notify->sendTranslated($user, 'auth.failed', 'auth.failed', []);

        Bus::assertDispatched(SendPushToTokenJob::class, fn (SendPushToTokenJob $j) => $j->queue === 'notification' && $j->token === 'tok-1');
        $this->assertSame([], $this->afterResponseCallbacks());
    }

    public function test_the_reset_mail_is_a_single_attempt_job_on_the_notification_queue(): void
    {
        $job = new SendPanelPasswordResetMailJob('a@example.test', 'https://x.test/t', 20, 'ar');

        $this->assertSame('notification', $job->queue);
        $this->assertSame(1, $job->tries, 'a mail that may have gone out is never sent twice');
    }

    /** the callbacks the bus left on the application for after the response (the framework has its own, of other kinds) */
    private function afterResponseCallbacks(): array
    {
        $p = new \ReflectionProperty(\Illuminate\Foundation\Application::class, 'terminatingCallbacks');

        return array_values(array_filter(
            $p->getValue($this->app),
            fn ($c) => $c instanceof \Closure && (new \ReflectionFunction($c))->getClosureThis() instanceof \Illuminate\Bus\Dispatcher,
        ));
    }

    private function fakeProvider(array &$sent): void
    {
        $this->app->make(PushProviders::class)->register(new class($sent) implements PushProvider {
            public function __construct(private array &$sent)
            {
            }

            public function key(): string
            {
                return 'firebase';
            }

            public function label(): string
            {
                return 'recording';
            }

            public function configured(): bool
            {
                return true;
            }

            public function send(array $tokens, string $title, string $body, array $data = [], array $options = []): mixed
            {
                $this->sent[] = [$tokens, $title, $body];

                return true;
            }

            public function settingsView(): ?string
            {
                return null;
            }
        });
    }
}
