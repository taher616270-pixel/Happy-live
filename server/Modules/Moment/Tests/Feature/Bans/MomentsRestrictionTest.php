<?php

namespace Modules\Moment\Tests\Feature\Bans;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * #123: "no interaction" on moments blocks publishing, commenting and liking
 * (owner decision). Reading and deleting one's own comment or like stay open.
 */
class MomentsRestrictionTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    public static function interactionRoutes(): array
    {
        return [
            'publish'        => ['POST', '/api/moment'],
            'comment'        => ['POST', '/api/moment/1/comment'],
            'like'           => ['POST', '/api/moment/1/like'],
        ];
    }

    /** @dataProvider interactionRoutes */
    public function test_every_interaction_route_is_guarded(string $method, string $uri): void
    {
        $this->assertRouteCarriesRestriction($method, $uri, 'moments');
    }

    public function test_an_interaction_from_a_restricted_user_is_refused_and_reading_is_not(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['uid' => (string) $user->id, 'duration' => 'permanent', 'restrictions' => ['moments']]);

        // The moment group's own feature gates answer before the ban check in
        // this schema; they are not what is measured here.
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
        ]);
        // the 'moments' switch row is CLOSED on a database that never had a moment (see 2026_10_19_110000)
        \Illuminate\Support\Facades\DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        \Illuminate\Support\Facades\Cache::flush();
        app()->setLocale('ar');
        $this->assertRefusedByRestriction($user, 'POST', '/api/moment/1/comment');

        $this->assertNotSame(377, $this->getJson('/api/moment')->getStatusCode(), 'reading must stay open');
    }
}
