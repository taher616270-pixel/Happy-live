<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Http\Controllers\Api\LevelBadgesController;
use Tests\TestCase;

/**
 * The badge list the app reads: GET api/levels/badges (the user ladders). Same uri, same login guard it had under the VIP controller.
 */
final class LevelBadgeRoutesAnswerTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->whereIn('type', [1, 2, 4, 5])->delete();
        Cache::forget('levels_chunks');
    }

    private function tier(int $type, int $level): void
    {
        DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $level * 10, 'img' => "img/{$type}-{$level}.png"]);
    }

    public function test_the_uri_is_answered_by_the_levels(): void
    {
        $levels = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'api/levels/badges');

        $this->assertNotNull($levels);
        $this->assertSame(LevelBadgesController::class . '@badges', $levels->getActionName());
        $this->assertContains('auth:sanctum', $levels->gatherMiddleware());
    }

    public function test_it_needs_a_logged_in_user(): void
    {
        $this->getJson('api/levels/badges?type=2')->assertUnauthorized();
    }

    public function test_the_user_badges_come_in_chunks_of_ten_per_ladder_and_leave_any_other_ladder_out(): void
    {
        foreach (range(1, 41) as $l) {
            $this->tier(2, $l);
        }
        $this->tier(1, 1);
        $this->tier(5, 1);
        $this->tier(4, 1);
        Sanctum::actingAs(User::factory()->create());

        $data = $this->getJson('api/levels/badges?type=2')->assertOk()->json('data');

        $this->assertSame(['sender', 'receiver', 'charge'], array_keys($data));
        $this->assertCount(5, $data['sender']);
        $this->assertSame(['minlevel' => 1, 'maxlevel' => 10, 'badge' => 'img/2-10.png'], $data['sender'][0]);
        $this->assertSame(['minlevel' => 41, 'maxlevel' => 41, 'badge' => 'img/2-41.png'], $data['sender'][4]);
        $this->assertCount(1, $data['receiver']);
        $this->assertCount(1, $data['charge']);
    }
}
