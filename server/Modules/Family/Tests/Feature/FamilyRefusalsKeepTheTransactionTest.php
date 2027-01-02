<?php

namespace Modules\Family\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Observers\FamilyObserver;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The refusals of join / getMembersList opened no transaction, so they must not roll one back (a rollBack there ended the caller's own
 * transaction: in tests the test's, in production nothing), and a delete that fails half way gives everything back.
 */
class FamilyRefusalsKeepTheTransactionTest extends TestCase
{
    use BaseFactoryColumns;
    use AppliesPanelBans;
    use DatabaseTransactions;

    private User $owner;
    private User $member;
    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $this->owner = $this->appUser();
        $this->member = $this->appUser();
        $this->family = Family::query()->create(['name' => 'tx-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->owner->id, 'num' => 20, 'image' => '']);
        foreach ([[$this->owner, 2], [$this->member, 0]] as [$user, $type]) {
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }
    }

    public function test_a_refused_join_does_not_touch_the_open_transaction(): void
    {
        Sanctum::actingAs($this->member->fresh());
        $level = DB::transactionLevel();

        $this->postJson('/api/families/join', ['family_id' => $this->family->id])->assertStatus(400)->assertJson(['success' => false]);

        $this->assertSame($level, DB::transactionLevel(), 'a refused join rolled a transaction back');
    }

    public function test_a_refused_members_list_does_not_touch_the_open_transaction(): void
    {
        Sanctum::actingAs($this->member->fresh());
        $level = DB::transactionLevel();

        $this->postJson('/api/families/getMembersList', ['family_id' => 99999999])->assertStatus(400)->assertJson(['success' => false]);

        $this->assertSame($level, DB::transactionLevel(), 'a refused members list rolled a transaction back');
    }

    public function test_a_delete_that_fails_half_way_gives_back_the_family_its_members_and_their_family_id(): void
    {
        Sanctum::actingAs($this->owner->fresh());
        Family::deleting(function () {
            throw new \RuntimeException('boom');
        });

        try {
            $this->getJson('/api/families/delete/' . $this->family->id)->assertStatus(400)->assertJson(['success' => false]);
        } finally {
            Family::flushEventListeners();
            Family::observe(FamilyObserver::class);
        }

        $this->assertSame(1, Family::query()->whereKey($this->family->id)->count());
        $this->assertSame(2, FamilyUser::query()->where('family_id', $this->family->id)->count());
        $this->assertSame(2, User::query()->whereIn('id', [$this->owner->id, $this->member->id])->where('family_id', $this->family->id)->count());
    }
}
