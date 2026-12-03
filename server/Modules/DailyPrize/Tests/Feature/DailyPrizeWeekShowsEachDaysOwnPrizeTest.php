<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Facades\RedisService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The week on the daily login screen shows, for every day, the prize the admin set for that day. A day with no prize is empty.
 * With one prize on day 1 the other six days used to show that same prize again (the day was wrapped by the number of prizes, 1).
 */
final class DailyPrizeWeekShowsEachDaysOwnPrizeTest extends TestCase
{
    use DatabaseTransactions;

    private function prize(int $week, int $order, int $coins): void
    {
        DB::table('daily_gifts')->insert(['type' => $week, 'order' => $order, 'gift_type' => 'coins', 'target' => (string) $coins, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function week(): array
    {
        RedisService::swap(new class {
            public array $kept = [];

            public function get($key)
            {
                return $this->kept[$key] ?? null;
            }

            public function update($key, $value): void
            {
                $this->kept[$key] = $value;
            }
        });
        $user = User::factory()->create();
        $response = $this->actingAs($user, 'sanctum')->getJson('/api/current-day')->assertOk();

        return $response->json('data.gift');
    }

    public function test_one_prize_on_day_one_is_shown_on_day_one_only_and_the_other_six_days_are_empty(): void
    {
        DB::table('daily_gifts')->delete();
        $this->prize(1, 1, 100);

        $week = $this->week();

        $this->assertCount(7, $week);
        $this->assertNotEmpty($week[0]['gift'], 'day 1 has the prize the admin set');
        for ($i = 1; $i < 7; $i++) {
            $this->assertSame($i + 1, $week[$i]['day']);
            $this->assertEmpty($week[$i]['gift'], 'day ' . ($i + 1) . ' has no prize and must not repeat day 1');
        }
    }

    public function test_two_different_prizes_each_stay_on_their_own_day_and_the_rest_is_empty(): void
    {
        DB::table('daily_gifts')->delete();
        $this->prize(1, 1, 100);
        $this->prize(1, 3, 300);

        $week = $this->week();

        $this->assertNotEmpty($week[0]['gift']);
        $this->assertEmpty($week[1]['gift']);
        $this->assertNotEmpty($week[2]['gift']);
        $this->assertNotSame($week[0]['gift'], $week[2]['gift']);
        foreach ([3, 4, 5, 6] as $i) {
            $this->assertEmpty($week[$i]['gift']);
        }
    }
}
