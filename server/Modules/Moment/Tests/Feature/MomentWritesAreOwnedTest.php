<?php

namespace Modules\Moment\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\MomentCommint;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Security audit 2026-10-11 (P2): DELETE /api/moment/{id} removed ANY user's moment, because the id in the URL was
 * trusted. A moment is removed by its author only. The comment delete had the same shape: a comment is removed by its
 * author or by the author of the moment it sits under, nobody else, and only under the moment named in the URL.
 */
class MomentWritesAreOwnedTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        // the 'moments' switch row is CLOSED on a database that never had a moment (see 2026_10_19_110000); these tests are about ownership
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function call_(string $method, string $uri)
    {
        return $this->withHeaders(['Accept' => 'application/json'])->json($method, $uri);
    }

    public function test_a_user_cannot_delete_someone_elses_moment(): void
    {
        $author = $this->appUser();
        $stranger = $this->appUser();
        $moment = Moment::query()->create(['user_id' => $author->id, 'description' => 'keep me']);

        Sanctum::actingAs($stranger);
        $response = $this->call_('DELETE', "/api/moment/{$moment->id}");

        $response->assertStatus(403);
        $this->assertNotNull(Moment::query()->find($moment->id), 'the stranger deleted a moment that is not his');
    }

    public function test_the_author_deletes_his_own_moment_and_a_missing_one_is_404(): void
    {
        $author = $this->appUser();
        $moment = Moment::query()->create(['user_id' => $author->id, 'description' => 'mine']);

        Sanctum::actingAs($author);
        $this->call_('DELETE', "/api/moment/{$moment->id}")->assertOk();
        $this->assertNull(Moment::query()->find($moment->id));
        $this->call_('DELETE', "/api/moment/{$moment->id}")->assertStatus(404);
    }

    public function test_only_the_comment_author_or_the_moment_author_deletes_a_comment(): void
    {
        $owner = $this->appUser();
        $commenter = $this->appUser();
        $stranger = $this->appUser();
        $moment = Moment::query()->create(['user_id' => $owner->id, 'description' => 'post']);
        $make = fn () => MomentCommint::query()->create(['user_id' => $commenter->id, 'moment_id' => $moment->id, 'comment' => 'hi']);

        $c = $make();
        Sanctum::actingAs($stranger);
        $this->call_('DELETE', "/api/moment/{$moment->id}/comment/{$c->id}")->assertStatus(403);
        $this->assertNotNull(MomentCommint::query()->find($c->id));

        Sanctum::actingAs($commenter);
        $this->call_('DELETE', "/api/moment/{$moment->id}/comment/{$c->id}")->assertOk();
        $this->assertNull(MomentCommint::query()->find($c->id));

        $c2 = $make();
        Sanctum::actingAs($owner);
        $this->call_('DELETE', "/api/moment/{$moment->id}/comment/{$c2->id}")->assertOk();
        $this->assertNull(MomentCommint::query()->find($c2->id));
    }

    public function test_a_comment_of_another_moment_is_not_reachable_through_this_moment(): void
    {
        $owner = $this->appUser();
        $other = $this->appUser();
        $mine = Moment::query()->create(['user_id' => $owner->id, 'description' => 'mine']);
        $theirs = Moment::query()->create(['user_id' => $other->id, 'description' => 'theirs']);
        $c = MomentCommint::query()->create(['user_id' => $other->id, 'moment_id' => $theirs->id, 'comment' => 'x']);

        Sanctum::actingAs($owner);
        $this->call_('DELETE', "/api/moment/{$mine->id}/comment/{$c->id}")->assertStatus(404);
        $this->assertNotNull(MomentCommint::query()->find($c->id));
    }
}
