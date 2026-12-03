<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\IpMiddleware;
use App\Jobs\TrackUserIpJob;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Unit Test: App\Http\Middleware\IpMiddleware
 *
 * Proves the read path no longer writes to the DB synchronously: the IP write
 * is deferred to TrackUserIpJob and gated by an atomic Cache::add so it is
 * dispatched at most once per (ip,uid) window (idempotency).
 */
class IpMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    private function pass(Request $request): Response
    {
        return (new IpMiddleware())->handle($request, fn () => new Response('ok'));
    }

    public function test_dispatches_track_ip_job_once_per_window(): void
    {
        $request = Request::create('/api/anything', 'GET');
        $request->server->set('REMOTE_ADDR', '203.0.113.10');

        // First request in the window: job dispatched.
        $this->pass($request);
        Queue::assertPushed(TrackUserIpJob::class, 1);

        // Subsequent requests with the same (ip,uid): gate is closed, no dispatch.
        $this->pass($request);
        $this->pass($request);
        Queue::assertPushed(TrackUserIpJob::class, 1);
    }

}
