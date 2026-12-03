<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Support\FeatureCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A feature that edits its own ladder rows says so with 'level_tiers.changed'; the levels feature is the one that clears the
 * ladder caches of the shared table. Firing the event must drop the cached ladders (a row of any type is read back).
 */
final class LevelTiersChangedClearsTheLadderCachesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_event_drops_the_cached_ladders_and_reads_the_table_again(): void
    {
        DB::table('level_tiers')->where('type', 4)->delete();
        DB::table('level_tiers')->insert(['type' => 4, 'level' => 1, 'exp' => 10, 'img' => 'a.png']);
        // what the readers of the ladder keep: the whole table, and the badge list in chunks
        Cache::forever('level_tiers', collect(['stale']));
        Cache::forever('levels_chunks', ['stale']);

        Event::dispatch('level_tiers.changed');

        $this->assertNotEquals(collect(['stale']), Cache::get('level_tiers'), 'the whole-table cache is rebuilt from the rows');
        $this->assertTrue(Cache::get('level_tiers')->contains(fn ($t) => (int) $t->type === 4 && (int) $t->level === 1), 'and now holds the type 4 row');
        foreach (['levels_chunks'] as $key) {
            $this->assertFalse(Cache::has($key), "{$key} is dropped");
        }
    }
}
