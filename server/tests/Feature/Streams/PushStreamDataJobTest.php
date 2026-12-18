<?php

declare(strict_types=1);

namespace Tests\Feature\Streams;

use App\Contracts\StreamEngine;
use App\Jobs\PushStreamDataJob;
use App\Support\NullPorts\NullStreamEngine;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * The worker side of a data frame: it goes to the engine the frame names (a class name in the payload), or to the one the base resolves for the contract
 * when it names none (a job queued by the rooms before the move carries no name); a name that is not an engine client is never built; a failed send is
 * logged and never retried into a storm.
 */
final class PushStreamDataJobTest extends TestCase
{
    public function test_without_a_name_the_frame_goes_to_the_engine_the_contract_resolves_to(): void
    {
        $this->mock(StreamEngine::class, function (MockInterface $engine) {
            $engine->shouldReceive('streamSendData')->once()->with('55', '{"Action":"A"}', null);
        });

        (new PushStreamDataJob('55', '{"Action":"A"}'))->handle();
    }

    public function test_a_named_engine_client_carries_the_frame_and_the_one_destination(): void
    {
        // NullStreamEngine is final: the container hands the mock out under its name
        $named = \Mockery::mock(StreamEngine::class);
        $named->shouldReceive('streamSendData')->once()->with('55', '{"Action":"A"}', 99);
        $this->app->instance(NullStreamEngine::class, $named);
        $this->mock(StreamEngine::class, function (MockInterface $engine) {
            $engine->shouldNotReceive('streamSendData');
        });

        (new PushStreamDataJob('55', '{"Action":"A"}', 99, NullStreamEngine::class))->handle();
    }

    public function test_a_name_that_is_not_an_engine_client_is_never_built(): void
    {
        Log::spy();
        NotAnEngineClient::$built = 0;

        (new PushStreamDataJob('55', '{}', null, NotAnEngineClient::class))->handle();

        $this->assertSame(0, NotAnEngineClient::$built, 'the container did not build what the payload named');
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message) => $message === 'PushStreamDataJob.engine_refused');
    }

    public function test_a_failed_send_is_logged_and_does_not_throw(): void
    {
        Log::spy();
        $this->mock(StreamEngine::class, function (MockInterface $engine) {
            $engine->shouldReceive('streamSendData')->once()->andThrow(new \RuntimeException('engine down'));
        });

        (new PushStreamDataJob('55', '{}'))->handle();

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message) => $message === 'PushStreamDataJob.send_failed');
    }

    public function test_the_payload_that_waits_in_the_queue_is_a_few_plain_strings(): void
    {
        $job = unserialize(serialize(new PushStreamDataJob('55', '{"Action":"A"}', [1, 2], NullStreamEngine::class)));

        $this->assertInstanceOf(PushStreamDataJob::class, $job);
        $this->assertStringNotContainsString('Closure', serialize($job));
        $this->assertStringContainsString(NullStreamEngine::class, serialize($job));
    }
}

/** a class the payload must never make the container build */
final class NotAnEngineClient
{
    public static int $built = 0;

    public function __construct()
    {
        self::$built++;
    }
}
