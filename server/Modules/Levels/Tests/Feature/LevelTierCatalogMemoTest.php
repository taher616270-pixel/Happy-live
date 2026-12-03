<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * The catalogue keeps the ladders it built for the rest of the request, and a write to a ladder empties that memory. The levels alone are enough
 * (these two were once proved through User::level_data, which is gone).
 */
final class LevelTierCatalogMemoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1 => 'star', 2 => 'gold'] as $type => $img) {
            LevelTier::query()->where('type', $type)->delete();
            foreach ([[1, 10], [2, 100], [3, 1000]] as [$level, $exp]) {
                LevelTier::query()->create(['type' => $type, 'level' => $level, 'exp' => $exp * $type, 'img' => "$img$level.png", 'di' => 0, 'co' => 0]);
            }
        }
        LevelTier::flushLevelCaches();
        $this->beforeApplicationDestroyed(fn () => LevelTier::flushLevelCaches());
    }

    /** a list of users asks for two ladders per user: the catalogue builds each ladder once per request, not 100 times for 50 users */
    public function test_a_list_of_fifty_users_reads_the_ladders_once(): void
    {
        $catalogue = app(LevelTierCatalog::class);
        $catalogue->byType(1); // warm
        $reads = 0;
        Event::listen(CacheHit::class, function ($e) use (&$reads) {
            if ($e->key === 'level_tiers') {
                $reads++;
            }
        });

        $images = [];
        foreach (range(1, 50) as $i) {
            $images[] = $catalogue->byType(1)[1]->img;
            $catalogue->byType(2);
        }

        $this->assertSame(array_fill(0, 50, 'star2.png'), $images);
        $this->assertLessThanOrEqual(2, $reads, "level_tiers was read {$reads} times for 50 users");
    }

    public function test_a_ladder_write_in_the_same_request_is_seen_after_the_flush(): void
    {
        $catalogue = app(LevelTierCatalog::class);
        $images = fn (): array => array_map(fn (LevelTierData $t) => $t->img, $catalogue->byType(1));
        $this->assertSame(['star1.png', 'star2.png', 'star3.png'], $images());

        LevelTier::query()->where('type', 1)->where('level', 2)->update(['img' => 'moved.png']);
        LevelTier::flushLevelCaches();

        $this->assertSame(['star1.png', 'moved.png', 'star3.png'], $images());
    }
}
