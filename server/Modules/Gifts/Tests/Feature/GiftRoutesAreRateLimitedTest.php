<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The gift routes used to strip every throttle from their group, so /api/gifts/send had no request limit at all. The send now carries
 * its own per-user limit (120 a minute: a combo is a burst of taps) instead of the shared per-IP throttle:api; the reads keep
 * the default throttle; the lucky send keeps its named limiter.
 */
class GiftRoutesAreRateLimitedTest extends TestCase
{
    /** @return list<string> */
    private function middlewareOf(string $uri, string $method): array
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array($method, $r->methods(), true));
        $this->assertNotNull($route, "no route {$method} {$uri}");

        // the router resolves the alias: throttle:120,1 comes back as the class name and its parameters
        return array_map(fn ($m) => str_replace(\Illuminate\Routing\Middleware\ThrottleRequests::class . ':', 'throttle:', (string) $m), Route::gatherRouteMiddleware($route));
    }

    public function test_the_send_has_its_own_limit_and_not_the_shared_one(): void
    {
        $middleware = $this->middlewareOf('api/gifts/send', 'POST');

        $this->assertContains('throttle:120,1', $middleware);
        $this->assertNotContains('throttle:api', $middleware, 'the shared per-IP limit would cap a combo');
    }

    public function test_the_reads_keep_the_default_throttle(): void
    {
        foreach (['api/gifts/v2', 'api/gift-categories', 'api/my_gifts', 'api/get-users-support'] as $uri) {
            $this->assertContains('throttle:api', $this->middlewareOf($uri, 'GET'), $uri . ' lost its request limit');
        }
    }

    public function test_the_lucky_send_keeps_its_named_limit(): void
    {
        if (! \Nwidart\Modules\Facades\Module::isEnabled('LuckyGifts')) {
            $this->markTestSkipped('needs the lucky add-on installed');
        }
        $middleware = $this->middlewareOf('api/gifts/v2/send-lucky-gift-combo', 'POST');

        $this->assertContains('throttle:lucky-gift', $middleware);
        $this->assertNotContains('throttle:api', $middleware);
    }

    public function test_the_121st_send_in_a_minute_is_refused_with_429(): void
    {
        Cache::flush();
        Sanctum::actingAs(User::factory()->create(['notification_id' => null]));

        $codes = [];
        for ($i = 1; $i <= 121; $i++) {
            // a body the controller refuses at validation: the limit counts the request, not what it does
            $codes[$i] = $this->postJson('/api/gifts/send', [], ['Idempotency-Key' => "limit-{$i}"])->getStatusCode();
        }

        $this->assertNotSame(429, $codes[120], 'the 120th request is still inside the limit');
        $this->assertSame(429, $codes[121], 'the 121st must be refused');
    }
}
