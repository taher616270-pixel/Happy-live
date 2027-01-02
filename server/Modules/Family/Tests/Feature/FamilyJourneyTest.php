<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Tests\Support\BaseFactoryColumns;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The family journey over HTTP on the base and this feature alone, the way the app walks it: a non-owner delete is
 * refused, the owner cannot leave, a user sits in one family, and the reads answer when the relations of other
 * features (country, profile, levels) are not installed.
 */
class FamilyJourneyTest extends TestCase
{
    use BaseFactoryColumns;
    use AppliesPanelBans;
    use DatabaseTransactions;

    private User $owner;
    private User $member;
    private User $other;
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
        $this->other = $this->appUser();
        $this->family = Family::query()->create(['name' => 'journey-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->owner->id, 'num' => 20, 'image' => '']);
        foreach ([[$this->owner, 2], [$this->member, 0]] as [$user, $type]) {
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }
    }

    public function test_a_delete_by_someone_who_is_not_the_owner_is_refused_and_the_family_stays(): void
    {
        Sanctum::actingAs($this->member->fresh());

        $this->getJson('/api/families/delete/' . $this->family->id)->assertStatus(400)->assertJson(['success' => false]);

        $this->assertSame(1, Family::query()->whereKey($this->family->id)->count());
        $this->assertSame(2, FamilyUser::query()->where('family_id', $this->family->id)->count());
    }

    public function test_a_refused_delete_opens_no_transaction_so_there_is_nothing_to_roll_back(): void
    {
        Sanctum::actingAs($this->member->fresh());

        $opened = 0;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\TransactionBeginning::class, function () use (&$opened) {
            $opened++;
        });

        $this->getJson('/api/families/delete/' . $this->family->id)->assertStatus(400)->assertJson(['success' => false]);
        $this->getJson('/api/families/delete/99999999')->assertStatus(400)->assertJson(['success' => false]);

        $this->assertSame(0, $opened, 'a refused delete opened a transaction');
    }

    public function test_the_owner_cannot_leave_and_the_family_keeps_its_owner(): void
    {
        Sanctum::actingAs($this->owner->fresh());

        $this->postJson('/api/families/exitFamily')->assertStatus(400)->assertJson(['success' => false]);

        $this->assertSame(1, FamilyUser::query()->where('family_id', $this->family->id)->where('user_id', $this->owner->id)->where('user_type', 2)->count());
    }

    public function test_a_member_can_still_leave(): void
    {
        Sanctum::actingAs($this->member->fresh());

        $this->postJson('/api/families/exitFamily')->assertStatus(201);

        $this->assertSame(0, FamilyUser::query()->where('user_id', $this->member->id)->count());
    }

    public function test_a_member_of_one_family_cannot_ask_to_join_another(): void
    {
        $second = Family::query()->create(['name' => 'second-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->other->id, 'num' => 20, 'image' => '']);
        FamilyUser::query()->create(['user_id' => $this->other->id, 'family_id' => $second->id, 'user_type' => 2, 'status' => 1]);
        Sanctum::actingAs($this->member->fresh());

        $this->postJson('/api/families/join', ['family_id' => $second->id])->assertStatus(400);

        $this->assertSame(0, FamilyUser::query()->where('user_id', $this->member->id)->where('family_id', $second->id)->count());
    }

    public function test_the_reads_answer_when_the_relations_of_other_features_are_not_installed(): void
    {
        // whatever feature gave the users these relations (or the empty stand-in a closed feature leaves), the reads must answer without them
        $prop = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers');
        $before = $prop->getValue();
        $without = $before;
        foreach (['country', 'profile', 'senderLevel'] as $relation) {
            unset($without[User::class][$relation]);
        }
        $prop->setValue(null, $without);
        try {
            foreach (['country', 'profile', 'senderLevel'] as $relation) {
                $this->assertFalse((new User)->isRelation($relation), 'precondition: ' . $relation . ' is really gone');
            }
            Sanctum::actingAs($this->member->fresh());

            $this->getJson('/api/families/show/' . $this->family->id)->assertOk()->assertJsonPath('data.id', $this->family->id);
            $this->getJson('/api/families/all')->assertOk();
            $this->postJson('/api/families/getMembersList', ['family_id' => $this->family->id])->assertOk();
            $this->postJson('/api/families/ranking', ['time' => 'today'])->assertOk();
        } finally {
            $prop->setValue(null, $before);
        }
    }

    public function test_the_members_list_reads_what_other_features_add_once_for_the_page_not_per_member(): void
    {
        Sanctum::actingAs($this->member->fresh());
        $queries = function (): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->postJson('/api/families/getMembersList', ['family_id' => $this->family->id])->assertOk();
            $log = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();

            return $log;
        };
        $join = function (int $type): void {
            $user = $this->appUser();
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => 1]);
        };
        // the page already has an admin and a plain member, so every list reads what the others add (a list with nobody in it reads nothing)
        $join(1);
        $join(0);
        $queries(); // warm what is cached
        $few = count($queries());

        foreach ([1, 0, 1, 0, 0, 1] as $type) {
            $join($type);
        }
        $queries(); // the new people are asked about once (what a feature caches per user is warm now), as the few were
        $many = $queries();

        // one batch read may be new (what a feature answers for ids it has not been asked about yet), a read per member is six more
        $this->assertLessThanOrEqual($few + 1, count($many), 'six more members must not add a read each: ' . implode(' | ', $many));
    }

    public function test_only_an_active_admin_row_makes_a_user_a_family_admin(): void
    {
        $flag = function (int $status, int $type): bool {
            $user = $this->appUser();
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => $status]);

            return (bool) User::query()->with('activeFamilyUser')->findOrFail($user->id)->is_family_admin;
        };

        $this->assertTrue($flag(1, 1), 'precondition: an active admin row is an admin');
        $this->assertFalse($flag(0, 1), 'a pending/left row (status 0) is not an admin');
        $this->assertFalse($flag(1, 0), 'a plain member is not an admin');
        $this->assertFalse($flag(1, 2), 'the owner row is not the admin flag');
    }

    public function test_a_relation_asked_with_a_columns_tail_is_kept_and_read_with_those_columns(): void
    {
        $known = new \ReflectionMethod(\Modules\Family\Support\FamilyUserReads::class, 'known');
        $known->setAccessible(true);
        $query = $known->invoke(null, User::query()->with(['family:id,name', 'nowhereToBeFound:id,name']));

        $this->assertSame(['family'], array_keys($query->getEagerLoads()), 'Eloquent turns the ":columns" tail into the relation constraint: a real relation stays, a missing one is dropped');
        $loaded = $query->where('id', $this->member->id)->firstOrFail()->family;
        $this->assertSame($this->family->id, $loaded->id);
        $this->assertEqualsCanonicalizing(['id', 'name'], array_keys($loaded->getAttributes()), 'only the asked columns come back');
    }

    public function test_the_listing_names_the_owner(): void
    {
        Sanctum::actingAs($this->other->fresh());

        $owner = $this->getJson('/api/families/all?search=' . $this->family->name)->assertOk()->json('data.0.owner');

        $this->assertSame($this->owner->id, $owner['id']);
        $this->assertSame($this->owner->name, $owner['name']);
    }
}
