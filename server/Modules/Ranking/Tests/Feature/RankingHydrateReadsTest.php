<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Ranking\Repositories\RankingRepository;
use Modules\Vip\Entities\UserVip;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The cards of the board are hydrated with a fixed number of reads: one row or thirty cost the same, on the real tables, and the VIP
 * level (read by the store call, not by the card's relation) is not loaded.
 */
#[Group('needs:Vip')]
final class RankingHydrateReadsTest extends RegressionTestCase
{
    /** @return list<array{member: string, score: float}> */
    private function board(int $rows): array
    {
        $top = [];
        for ($i = 0; $i < $rows; $i++) {
            $u = $this->makeUser();
            UserVip::create(['user_id' => $u->id, 'vip_id' => 1, 'level' => 3, 'expire' => 0, 'is_used' => 1]);
            $top[] = ['member' => (string) $u->id, 'score' => (float) (100 - $i)];
        }

        return $top;
    }

    private function reads(array $top): int
    {
        Cache::flush();
        $n = 0;
        DB::listen(function () use (&$n) {
            $n++;
        });
        $out = (new RankingRepository())->hydrateRanking($top, 'userSend', 1);
        $this->assertCount(count($top), $out);

        return $n;
    }

    public function test_one_row_and_thirty_rows_cost_the_same_reads_on_the_real_tables(): void
    {
        $one = $this->board(1);
        $thirty = $this->board(30);
        $this->reads($one); // boots what lives in memory (schema checks)

        $a = $this->reads($one);
        $b = $this->reads($thirty);

        $this->assertSame($a, $b, "1 row: $a reads, 30 rows: $b");
        $this->assertLessThanOrEqual(6, $b, 'profile, vip, country, medals (+ level, achievement): no read for the VIP level');
    }

    public function test_the_vip_level_relation_is_not_loaded_on_the_card(): void
    {
        $card = (new RankingRepository())->hydrateRanking($this->board(1), 'userSend', 1)->first()->userSend;

        $this->assertTrue($card->relationLoaded('UserVip'));
        $this->assertFalse($card->UserVip->relationLoaded('OVip'));
    }
}
