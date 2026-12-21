<?php

namespace Modules\GamesUtd\Tests\Unit\Middleware;

use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** VerifyLeaderCCMiddleWare::findUserByToken reads the cache first, and the cached miss is mapped back to null. */
class VerifyLeaderCCTokenCacheTest extends TestCase
{
    private function cacheKeyFor(string $plainToken): string
    {
        return 'leadercc:token:' . hash('sha256', $plainToken);
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    /** A cached resolution is returned without the database. */
    public function test_cached_token_resolution_is_returned()
    {
        $plain = 'plainabc123';
        Cache::put($this->cacheKeyFor($plain), 4242, 60);

        $userId = (new VerifyLeaderCCMiddleWare())->findUserByToken($plain);

        $this->assertSame(4242, $userId);
    }

    /** The pipe-prefixed token is split before hashing and caching. */
    public function test_token_with_pipe_prefix_uses_plain_part()
    {
        $plain = 'plainwithpipe';
        // findUserByToken takes the part AFTER the pipe as the plain token.
        Cache::put($this->cacheKeyFor($plain), 777, 60);

        $userId = (new VerifyLeaderCCMiddleWare())->findUserByToken('99|' . $plain);

        $this->assertSame(777, $userId);
    }

    /** The cached 0 ("no such token") is mapped back to null. */
    public function test_miss_sentinel_maps_to_null()
    {
        $plain = 'missingtoken';
        Cache::put($this->cacheKeyFor($plain), 0, 60);

        $userId = (new VerifyLeaderCCMiddleWare())->findUserByToken($plain);

        $this->assertNull($userId);
    }
}
