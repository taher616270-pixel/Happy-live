<?php

namespace Modules\Wallet\Tests\Unit\Idempotency;

use App\Http\Middleware\EnsureIdempotentRequest;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Deliberately NOT extending Tests\TestCase / using RefreshDatabase: this
 * class boots its own private in-memory SQLite connection through Eloquent's
 * Capsule, so it never touches — and never needs — the shared .env.testing
 * database (meow_refresh_suite) that tests/bootstrap.php's schema gate
 * guards. The guard under test (App\Http\Middleware\EnsureIdempotentRequest)
 * only calls Eloquent statics on App\Models\IdempotencyKey, which resolve
 * through whatever connection Capsule::setAsGlobal() installs, plus a bare
 * Illuminate\Container\Container carrying just a 'config' repository (so the
 * global config() helper the guard calls resolves) — no app boot, no HTTP
 * kernel, no route table required.
 *
 * CONCURRENCY IS NOT EXERCISED HERE. Every test below runs single-threaded
 * against SQLite in memory — it proves the guard's LOGIC (claim / replay /
 * fingerprint mismatch / record-on-failure), not that two truly simultaneous
 * requests on real MySQL serialize correctly. That guarantee is carried by
 * the UNIQUE(user_id, endpoint, idempotency_key) index itself (InnoDB blocks
 * the second insert until the first's transaction resolves — the same
 * primitive game_processed_orders and wallet_logs.operation_key already rely
 * on in production) and has NOT been measured here under real concurrent
 * load. Do not read passing tests in this file as proof the race is covered.
 *
 * Run standalone (skips tests/bootstrap.php's global schema gate entirely,
 * which is the point — this suite needs no shared database at all):
 *
 *   vendor/bin/phpunit --no-configuration Modules/Wallet/Tests/Unit/Idempotency/EnsureIdempotentRequestTest.php
 */
class EnsureIdempotentRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $capsule = new Capsule();
        $capsule->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        Capsule::schema()->create('idempotency_keys', function ($table) {
            $table->increments('id');
            $table->unsignedBigInteger('user_id');
            $table->string('endpoint', 64);
            $table->string('idempotency_key', 120);
            $table->string('request_fingerprint', 64)->nullable();
            $table->string('status', 16)->default('processing');
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'endpoint', 'idempotency_key']);
        });

        // Bare container so config('idempotency.enforce_key', ...) resolves.
        // Default false — matches config/idempotency.php's own default.
        $container = new Container();
        $container->instance('config', new ConfigRepository(['idempotency' => ['enforce_key' => false, 'headerless_window_seconds' => 10]]));
        $container->instance('translator', new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader(), 'en'));
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        parent::tearDown();
    }

    private function enforceKeyRequired(bool $enforce): void
    {
        Container::getInstance()->make('config')->set('idempotency.enforce_key', $enforce);
    }

    private function request(string $key = 'fixed-key-1', array $payload = ['vip_id' => 3]): Request
    {
        $request = Request::create('/api/vip/buyVip', 'POST', $payload);
        $request->headers->set('Idempotency-Key', $key);
        $request->setUserResolver(fn () => (object) ['id' => 42]);

        return $request;
    }

    /**
     * THE BROKEN SHAPE, measured on production (a VIP 3,
     * 300,000 coins, two rows 4 seconds apart, amount_before proving the
     * second charge landed on the balance the first had already reduced).
     * Calling the same handler twice with an identical retry, with nothing
     * guarding it, charges twice — DB::transaction only makes ONE call
     * atomic, it never stops a second identical call from running.
     */
    public function test_without_the_guard_a_retried_purchase_charges_twice(): void
    {
        $charges = 0;
        $handler = function () use (&$charges) {
            $charges++;

            return new JsonResponse(['errorCode' => 1, 'balance' => 1000 - $charges * 300]);
        };

        $handler($this->request());
        $handler($this->request());

        $this->assertSame(2, $charges, 'unguarded retry must reproduce the measured double-charge');
    }

    public function test_identical_retry_is_served_the_cached_response_and_charges_once(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse(['errorCode' => 1, 'balance' => 1000 - $charges * 300]);
        };

        $first = $middleware->handle($this->request(), $next, 'vip.buy');
        $second = $middleware->handle($this->request(), $next, 'vip.buy');

        $this->assertSame(1, $charges, 'the second identical call must not re-run the charge');
        $this->assertSame($first->getContent(), $second->getContent(), 'the retry must get back the exact first response');
        $this->assertSame(200, $second->getStatusCode());
    }

    public function test_same_key_with_a_different_payload_is_rejected_not_replayed(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse(['errorCode' => 1]);
        };

        $middleware->handle($this->request('same-key', ['vip_id' => 3]), $next, 'vip.buy');
        $second = $middleware->handle($this->request('same-key', ['vip_id' => 99]), $next, 'vip.buy');

        $this->assertSame(1, $charges, 'a reused key with a different payload must never re-run OR replay');
        $this->assertSame(409, $second->getStatusCode());
    }

    /**
     * DEFAULT behaviour (idempotency.enforce_key = false, matching
     * config/idempotency.php). A missing key must NOT block the purchase:
     * every already-published app build sends no header at all, and clients
     * here measurably run stale builds for weeks (see
     * reference-clients-on-stale-kits). Rejecting unconditionally would break
     * every published app the moment this middleware is attached to a route.
     */
    public function test_missing_header_passes_through_unguarded_by_default(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse(['errorCode' => 1]);
        };

        $request = Request::create('/api/vip/buyVip', 'POST', ['vip_id' => 3]);
        $request->setUserResolver(fn () => (object) ['id' => 42]);

        $response = $middleware->handle($request, $next, 'vip.buy');

        $this->assertSame(1, $charges, 'a missing key must not block the charge by default');
        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Per-deployment opt-in (IDEMPOTENCY_ENFORCE_KEY=true for a given
     * client): once THAT client's published build is measured to be sending
     * the header, its config flag flips true and a missing key is rejected.
     */
    public function test_missing_header_is_rejected_once_enforcement_is_enabled(): void
    {
        $this->enforceKeyRequired(true);

        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse([]);
        };

        $request = Request::create('/api/vip/buyVip', 'POST', ['vip_id' => 3]);
        $request->setUserResolver(fn () => (object) ['id' => 42]);

        $response = $middleware->handle($request, $next, 'vip.buy');

        $this->assertSame(0, $charges);
        $this->assertSame(428, $response->getStatusCode());
    }

    /**
     * A 5xx is NOT "nothing happened": the charge can commit and something
     * after the commit can still throw. Releasing the key let the app's retry
     * (same key, by spec) charge a second time. The retry must get the same
     * 5xx back and the charge must run once.
     */
    public function test_a_5xx_response_is_recorded_so_the_retry_does_not_charge_again(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return $charges === 1
                ? new JsonResponse(['error' => 'boom after commit'], 500)
                : new JsonResponse(['errorCode' => 1], 200);
        };

        $middleware->handle($this->request(), $next, 'vip.buy');
        $second = $middleware->handle($this->request(), $next, 'vip.buy');

        $this->assertSame(1, $charges, 'a 500 whose charge may have committed must never be re-run on the same key');
        $this->assertSame(500, $second->getStatusCode());
        $this->assertSame('true', $second->headers->get('Idempotent-Replayed'));
    }

    public function test_an_uncaught_exception_is_recorded_and_the_retry_is_not_re_run(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            throw new \RuntimeException('died after the charge committed');
        };

        try {
            $middleware->handle($this->request(), $next, 'vip.buy');
            $this->fail('expected the exception to propagate to the caller');
        } catch (\RuntimeException $e) {
            // expected
        }

        $second = $middleware->handle($this->request(), $next, 'vip.buy');

        $this->assertSame(1, $charges);
        $this->assertSame(500, $second->getStatusCode());
    }

    /** The replay is the first response byte for byte: `{}` stays `{}`. */
    public function test_the_replay_is_byte_identical_to_the_first_response(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $next = fn () => new JsonResponse(['success' => true, 'message' => 'Done', 'data' => new \stdClass()], 201);

        $first = $middleware->handle($this->request(), $next, 'vip.buy');
        $second = $middleware->handle($this->request(), $next, 'vip.buy');

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertStringContainsString('"data":{}', (string) $second->getContent());
        $this->assertSame(201, $second->getStatusCode());
    }

    /** A second request arriving while the first still holds the key. */
    public function test_a_concurrent_duplicate_gets_409_in_progress_and_does_not_charge(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $inner = null;
        $next = function () use (&$charges, &$inner, $middleware) {
            $charges++;
            // the duplicate lands while this charge is still running
            $inner = $middleware->handle($this->request(), function () use (&$charges) {
                $charges++;

                return new JsonResponse([]);
            }, 'vip.buy');

            return new JsonResponse(['errorCode' => 1]);
        };

        $middleware->handle($this->request(), $next, 'vip.buy');

        $this->assertSame(1, $charges);
        $this->assertSame(409, $inner->getStatusCode());
        $this->assertStringContainsString('in progress', (string) $inner->getContent());
    }

    /**
     * The reel / moment id is in the PATH, not the body. Same key + same body
     * + different reel is a different purchase and must be refused, not
     * served the first reel's response.
     */
    public function test_route_parameters_are_part_of_the_fingerprint(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse(['errorCode' => 1]);
        };

        $middleware->handle($this->routedRequest('k', 5), $next, 'reel.gift');
        $second = $middleware->handle($this->routedRequest('k', 6), $next, 'reel.gift');

        $this->assertSame(1, $charges);
        $this->assertSame(409, $second->getStatusCode());
        $this->assertStringContainsString('different request', (string) $second->getContent());
    }

    public function test_keys_are_scoped_per_user(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse(['charge' => $charges]);
        };

        $middleware->handle($this->request('shared'), $next, 'vip.buy');

        $other = $this->request('shared');
        $other->setUserResolver(fn () => (object) ['id' => 43]);
        $response = $middleware->handle($other, $next, 'vip.buy');

        $this->assertSame(2, $charges, "another user's key must never block or replay into this user's purchase");
        $this->assertSame('{"charge":2}', $response->getContent());
    }

    public function test_an_oversized_key_is_rejected_before_anything_runs(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;

        $response = $middleware->handle($this->request(str_repeat('a', 121)), function () use (&$charges) {
            $charges++;

            return new JsonResponse([]);
        }, 'vip.buy');

        $this->assertSame(0, $charges);
        $this->assertSame(400, $response->getStatusCode());
    }

    // ---------------------------------------------------------- header-less

    private function headerlessRequest(array $payload = ['vip_id' => 3, 'type' => '0']): Request
    {
        $request = Request::create('/api/vips/buyVip', 'POST', $payload);
        $request->setUserResolver(fn () => (object) ['id' => 42]);

        return $request;
    }

    public function test_headerless_identical_repeat_inside_the_window_is_refused_on_an_opted_in_route(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse(['errorCode' => 1], 201);
        };

        $first = $middleware->handle($this->headerlessRequest(), $next, 'vip.buy', 'headerless');
        $second = $middleware->handle($this->headerlessRequest(), $next, 'vip.buy', 'headerless');

        $this->assertSame(201, $first->getStatusCode());
        $this->assertSame(1, $charges, 'the measured production shape: VIP 3 twice within 4 seconds, no header');
        $this->assertSame(409, $second->getStatusCode());
    }

    public function test_headerless_different_purchase_inside_the_window_still_runs(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse([]);
        };

        $middleware->handle($this->headerlessRequest(['vip_id' => 3]), $next, 'vip.buy', 'headerless');
        $middleware->handle($this->headerlessRequest(['vip_id' => 4]), $next, 'vip.buy', 'headerless');

        $this->assertSame(2, $charges);
    }

    public function test_headerless_identical_repeat_after_the_window_is_a_new_purchase(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse([]);
        };

        $middleware->handle($this->headerlessRequest(), $next, 'vip.buy', 'headerless');

        Capsule::table('idempotency_keys')->update(['created_at' => Carbon::now()->subSeconds(11)]);

        $second = $middleware->handle($this->headerlessRequest(), $next, 'vip.buy', 'headerless');

        $this->assertSame(2, $charges);
        $this->assertSame(200, $second->getStatusCode());
    }

    /**
     * The first header-less purchase is SLOW (stuck on the buyer's row lock)
     * and still running when the window passes. The identical repeat must not
     * free its key and charge alongside it.
     */
    public function test_headerless_repeat_after_the_window_is_refused_while_the_first_is_still_running(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $inner = null;
        $next = function () use (&$charges, &$inner, $middleware) {
            $charges++;
            Capsule::table('idempotency_keys')->update(['created_at' => Carbon::now()->subSeconds(11)]);

            $inner = $middleware->handle($this->headerlessRequest(), function () use (&$charges) {
                $charges++;

                return new JsonResponse([]);
            }, 'vip.buy', 'headerless');

            return new JsonResponse([]);
        };

        $middleware->handle($this->headerlessRequest(), $next, 'vip.buy', 'headerless');

        $this->assertSame(1, $charges, 'a slow first purchase past the window must still block its identical repeat');
        $this->assertSame(409, $inner->getStatusCode());
    }

    /** A dead worker's 'processing' row must not block the purchase until the prune. */
    public function test_headerless_processing_row_of_a_dead_worker_does_not_block_forever(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse([]);
        };

        $middleware->handle($this->headerlessRequest(), $next, 'vip.buy', 'headerless');

        // the worker died mid-charge, 301s ago: its row never left 'processing'
        Capsule::table('idempotency_keys')->update([
            'status' => 'processing',
            'created_at' => Carbon::now()->subSeconds(301),
        ]);

        $middleware->handle($this->headerlessRequest(), $next, 'vip.buy', 'headerless');

        $this->assertSame(2, $charges);
    }

    /** Gifts: sent repeatedly on purpose, so their routes do not opt in. */
    public function test_headerless_repeats_are_untouched_on_a_route_that_did_not_opt_in(): void
    {
        $middleware = new EnsureIdempotentRequest();
        $charges = 0;
        $next = function () use (&$charges) {
            $charges++;

            return new JsonResponse([]);
        };

        $middleware->handle($this->headerlessRequest(), $next, 'gift.send');
        $middleware->handle($this->headerlessRequest(), $next, 'gift.send');
        $middleware->handle($this->headerlessRequest(), $next, 'gift.send');

        $this->assertSame(3, $charges);
        $this->assertSame(0, Capsule::table('idempotency_keys')->count(), 'no row is written for an unguarded header-less request');
    }

    private function routedRequest(string $key, int $realId): Request
    {
        $request = Request::create('/api/reals/' . $realId . '/gift', 'POST', ['gift_id' => 1, 'num' => 1]);
        $request->headers->set('Idempotency-Key', $key);
        $request->setUserResolver(fn () => (object) ['id' => 42]);

        $route = (new Route('POST', 'api/reals/{real_id}/gift', fn () => null))->bind($request);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }
}
