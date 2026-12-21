<?php

namespace Modules\GamesUtd\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** A 429 on api/* speaks about gifts only on a throttled gift route; every other route gets the general wording. */
class ThrottleMessageIsNotAboutGiftsEverywhereTest extends TestCase
{
    use \Modules\GamesUtd\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Route::middleware('api')->post('api/qa-throttle-probe', fn () => response()->json(['ok' => true]));
        Route::middleware('api')->post('api/qa-gift-throttle-probe', fn () => response()->json(['ok' => true]));
        // The 'api' limiter's bucket for an anonymous caller from 127.0.0.1, filled to its 90.
        $key = md5('api' . '127.0.0.1');
        for ($i = 0; $i < 90; $i++) {
            RateLimiter::hit($key, 60);
        }
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    public function test_a_throttled_non_gift_route_gets_the_neutral_message(): void
    {
        $r = $this->postJson('/api/qa-throttle-probe')->assertStatus(429);
        $this->assertSame(__('api_responses.too_many_requests_generic'), $r->json('message'));
        $this->assertStringNotContainsString('gift', strtolower($r->json('message')));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:Gifts')]
    public function test_a_throttled_gift_route_keeps_the_gift_message(): void
    {
        $this->requireFeatures('Gifts');
        $r = $this->postJson('/api/qa-gift-throttle-probe')->assertStatus(429);
        $this->assertSame(__('Please wait a moment before sending more gifts'), $r->json('message'));
    }
}
