<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Who may change a family member's role and who may remove a member.
 *
 * Only the owner changes roles; the target must be an accepted member (status 1) of that same family and never the
 * owner; the admin cap is checked under a lock on the family row. The owner removes anyone but themself, an admin
 * removes ordinary members only, an ordinary member removes nobody. The role checked is the caller's. Requests are
 * sent exactly as the app sends them (query string on POST).
 */
class FamilyRolePolicyTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private User $owner;
    private User $admin;
    private User $member;
    private User $stranger;
    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('This guard measures a real schema; it needs the MySQL test DB.');
        }

        Cache::flush();
        Queue::fake();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->owner = $this->appUser();
        $this->admin = $this->appUser();
        $this->member = $this->appUser();
        $this->stranger = $this->appUser();

        $this->family = Family::query()->create([
            'name' => 'policy-' . uniqid(),
            'introduce' => 'x',
            'notice' => 'y',
            'user_id' => $this->owner->id,
            'num' => 20,
            'image' => '',
        ]);

        foreach ([[$this->owner, 2], [$this->admin, 1], [$this->member, 0]] as [$user, $type]) {
            FamilyUser::query()->create([
                'user_id' => $user->id,
                'family_id' => $this->family->id,
                'user_type' => $type,
                'status' => 1,
            ]);
        }
    }

    private function role(User $user): ?int
    {
        $value = DB::table('family_user')
            ->where('family_id', $this->family->id)->where('user_id', $user->id)->where('status', 1)
            ->value('user_type');

        return $value === null ? null : (int) $value;
    }

    private function setRole(User $actor, User $target, int $type, ?int $familyId = null)
    {
        Sanctum::actingAs($actor->fresh());

        return $this->postJson('/api/families/change_user_type?' . http_build_query([
            'family_id' => $familyId ?? $this->family->id,
            'user_id' => $target->id,
            'type' => $type,
        ]));
    }

    private function remove(User $actor, User $target, ?int $familyId = null)
    {
        Sanctum::actingAs($actor->fresh());

        return $this->postJson('/api/families/remove_user?' . http_build_query([
            'family_id' => $familyId ?? $this->family->id,
            'user_id' => $target->id,
        ]));
    }

    // ------------------------------------------------------------- roles

    public function test_a_stranger_cannot_promote_a_member(): void
    {
        $this->setRole($this->stranger, $this->member, 1);

        $this->assertSame(0, $this->role($this->member));
    }

    public function test_a_stranger_cannot_demote_an_admin(): void
    {
        $this->setRole($this->stranger, $this->admin, 0);

        $this->assertSame(1, $this->role($this->admin));
    }

    public function test_a_member_cannot_promote_themself(): void
    {
        $this->setRole($this->member, $this->member, 1);

        $this->assertSame(0, $this->role($this->member));
    }

    public function test_an_admin_cannot_change_roles(): void
    {
        $this->setRole($this->admin, $this->member, 1);

        $this->assertSame(0, $this->role($this->member));
    }

    public function test_nobody_can_change_the_owners_role(): void
    {
        $this->setRole($this->owner, $this->owner, 0);
        $this->setRole($this->stranger, $this->owner, 0);

        $this->assertSame(2, $this->role($this->owner));
    }

    public function test_the_owner_still_promotes_and_demotes(): void
    {
        $this->setRole($this->owner, $this->member, 1)->assertOk();
        $this->assertSame(1, $this->role($this->member));

        $this->setRole($this->owner, $this->member, 0)->assertOk();
        $this->assertSame(0, $this->role($this->member));
    }

    public function test_a_target_outside_the_family_is_refused(): void
    {
        $response = $this->setRole($this->owner, $this->stranger, 1);

        $response->assertStatus(400);
        $this->assertNull($this->role($this->stranger));
    }

    public function test_the_admin_cap_holds(): void
    {
        // num_admins is 2 with no family level: the existing admin plus one more.
        $second = $this->appUser();
        $third = $this->appUser();
        foreach ([$second, $third] as $user) {
            FamilyUser::query()->create([
                'user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => 0, 'status' => 1,
            ]);
        }

        $this->setRole($this->owner, $second, 1)->assertOk();
        $this->setRole($this->owner, $third, 1)->assertStatus(400);

        $this->assertSame(0, $this->role($third));
    }

    // ----------------------------------------------------------- removal

    public function test_a_stranger_cannot_remove_an_admin(): void
    {
        $this->remove($this->stranger, $this->admin);

        $this->assertSame(1, $this->role($this->admin));
    }

    public function test_a_stranger_cannot_remove_a_member(): void
    {
        $this->remove($this->stranger, $this->member);

        $this->assertSame(0, $this->role($this->member));
    }

    public function test_a_member_cannot_remove_anyone(): void
    {
        $other = $this->appUser();
        FamilyUser::query()->create([
            'user_id' => $other->id, 'family_id' => $this->family->id, 'user_type' => 0, 'status' => 1,
        ]);

        $this->remove($this->member, $other);
        $this->remove($this->member, $this->admin);

        $this->assertSame(0, $this->role($other));
        $this->assertSame(1, $this->role($this->admin));
    }

    public function test_an_admin_removes_an_ordinary_member(): void
    {
        $this->remove($this->admin, $this->member)->assertOk();

        $this->assertNull($this->role($this->member));
        $this->assertEmpty(DB::table('users')->where('id', $this->member->id)->value('family_id'));
    }

    public function test_an_admin_cannot_remove_an_admin_or_the_owner(): void
    {
        $other = $this->appUser();
        FamilyUser::query()->create([
            'user_id' => $other->id, 'family_id' => $this->family->id, 'user_type' => 1, 'status' => 1,
        ]);

        $this->remove($this->admin, $other);
        $this->remove($this->admin, $this->owner);

        $this->assertSame(1, $this->role($other));
        $this->assertSame(2, $this->role($this->owner));
    }

    public function test_the_owner_removes_an_admin_and_a_member(): void
    {
        $this->remove($this->owner, $this->admin)->assertOk();
        $this->remove($this->owner, $this->member)->assertOk();

        $this->assertNull($this->role($this->admin));
        $this->assertNull($this->role($this->member));
    }

    public function test_the_owner_cannot_remove_themself_and_a_foreign_target_is_refused(): void
    {
        $this->remove($this->owner, $this->owner);
        $this->assertSame(2, $this->role($this->owner));

        $this->remove($this->owner, $this->stranger)->assertStatus(400);
    }

    // ---------------------------------- pending (status 0) rows are not roles

    private function pendingApplicant(int $userType): User
    {
        $applicant = $this->appUser();
        FamilyUser::query()->create([
            'user_id' => $applicant->id, 'family_id' => $this->family->id, 'user_type' => $userType, 'status' => 0,
        ]);

        return $applicant;
    }

    private function pendingRowExists(User $user): bool
    {
        return DB::table('family_user')
            ->where('family_id', $this->family->id)->where('user_id', $user->id)->where('status', 0)->exists();
    }

    public function test_a_pending_row_does_not_make_the_caller_an_admin_who_can_remove_a_member(): void
    {
        // A waiting applicant whose row carries user_type 1 is not an admin: only accepted rows count.
        $applicant = $this->pendingApplicant(1);

        $this->remove($applicant, $this->member)->assertStatus(400);

        $this->assertSame(0, $this->role($this->member));
    }

    public function test_a_pending_row_does_not_make_the_caller_an_owner_who_can_remove_an_admin(): void
    {
        $applicant = $this->pendingApplicant(2);

        $this->remove($applicant, $this->admin)->assertStatus(400);

        $this->assertSame(1, $this->role($this->admin));
    }

    public function test_a_pending_applicant_is_not_a_member_that_can_be_removed_or_listed_as_a_role(): void
    {
        $applicant = $this->pendingApplicant(0);

        $this->remove($this->owner, $applicant)->assertStatus(400);

        $this->assertTrue($this->pendingRowExists($applicant), 'removal touched a request that was never accepted');
        $this->assertNull($this->role($applicant));
    }

    /** Guards a DIFFERENT path (FamilyUserRepository::getFamilyUser has its own status filter), not roleOf: see FamilyUserRoleOfTest. */
    public function test_a_pending_applicant_cannot_be_promoted_before_acceptance_via_get_family_user(): void
    {
        $applicant = $this->pendingApplicant(0);

        $this->setRole($this->owner, $applicant, 1)->assertStatus(400);

        $this->assertTrue($this->pendingRowExists($applicant));
        $this->assertSame(0, (int) DB::table('family_user')
            ->where('family_id', $this->family->id)->where('user_id', $applicant->id)->value('user_type'));
    }

    // ------------------------------------------ cross-family (IDOR), expelled

    /** @return array{0: Family, 1: User, 2: User, 3: User} family B with its owner, admin and member */
    private function otherFamily(): array
    {
        $o = $this->appUser();
        $a = $this->appUser();
        $m = $this->appUser();
        $f = Family::query()->create([
            'name' => 'b-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $o->id,
            'num' => 20, 'image' => '',
        ]);
        foreach ([[$o, 2], [$a, 1], [$m, 0]] as [$u, $t]) {
            FamilyUser::query()->create(['user_id' => $u->id, 'family_id' => $f->id, 'user_type' => $t, 'status' => 1]);
            DB::table('users')->where('id', $u->id)->update(['family_id' => $f->id]);
        }

        return [$f, $o, $a, $m];
    }

    private function acceptedRole(User $u, int $familyId): ?int
    {
        $v = DB::table('family_user')
            ->where('family_id', $familyId)->where('user_id', $u->id)->where('status', 1)->value('user_type');

        return $v === null ? null : (int) $v;
    }

    public function test_cross_family_remove_and_role_change_are_refused(): void
    {
        [$fb, , $ab, $mb] = $this->otherFamily();

        // an admin / the owner of family A aims at members of family B, naming either family
        foreach ([$this->admin, $this->owner] as $someone) {
            foreach ([$this->family->id, $fb->id] as $fid) {
                $this->remove($someone, $mb, $fid);
                $this->remove($someone, $ab, $fid);
                $this->setRole($someone, $mb, 1, $fid);
                $this->setRole($someone, $ab, 0, $fid);
            }
        }

        $this->assertSame(0, $this->acceptedRole($mb, $fb->id), 'member of B untouched');
        $this->assertSame(1, $this->acceptedRole($ab, $fb->id), 'admin of B untouched');
        $this->assertSame($fb->id, (int) DB::table('users')->where('id', $mb->id)->value('family_id'));
        $this->assertSame($fb->id, (int) DB::table('users')->where('id', $ab->id)->value('family_id'));
    }

    public function test_an_expelled_admin_has_no_power_afterwards(): void
    {
        $holder = $this->appUser();
        FamilyUser::query()->create([
            'user_id' => $holder->id, 'family_id' => $this->family->id, 'user_type' => 0, 'status' => 1,
        ]);

        $this->remove($this->owner, $this->admin)->assertOk();
        $this->remove($this->admin, $holder);

        $this->assertSame(0, $this->acceptedRole($holder, $this->family->id));
    }

    public function test_an_admin_of_another_family_cannot_refuse_or_accept_this_familys_request(): void
    {
        [, , $ab] = $this->otherFamily();
        $applicant = $this->appUser();
        $req = FamilyUser::query()->create([
            'user_id' => $applicant->id, 'family_id' => $this->family->id, 'user_type' => 0, 'status' => 0,
        ]);

        Sanctum::actingAs($ab->fresh());
        $this->postJson('/api/families/take_action?' . http_build_query(['req_id' => $req->id, 'status' => 2]));
        $this->assertSame(1, DB::table('family_user')->where('id', $req->id)->count());

        $this->postJson('/api/families/take_action?' . http_build_query(['req_id' => $req->id, 'status' => 1]));
        $this->assertSame(0, (int) DB::table('family_user')->where('id', $req->id)->value('status'));
    }

    public function test_promotion_reads_the_family_row_under_a_lock(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->setRole($this->owner, $this->member, 1)->assertOk();

        $locked = array_filter($queries, fn ($sql) => stripos($sql, 'from `families`') !== false && stripos($sql, 'for update') !== false);
        $this->assertNotEmpty($locked, 'the admin cap is checked without locking the family row');
    }

    // ------------------------------------------------- join requests

    private function pendingRequest(): int
    {
        $applicant = $this->appUser();

        return (int) FamilyUser::query()->create([
            'user_id' => $applicant->id, 'family_id' => $this->family->id, 'user_type' => 0, 'status' => 0,
        ])->id;
    }

    private function refuse(User $actor, int $requestId)
    {
        Sanctum::actingAs($actor->fresh());

        return $this->postJson('/api/families/take_action', ['req_id' => $requestId, 'status' => 2]);
    }

    public function test_a_stranger_cannot_refuse_a_join_request_of_another_family(): void
    {
        $id = $this->pendingRequest();

        $this->refuse($this->stranger, $id);

        $this->assertTrue(DB::table('family_user')->where('id', $id)->exists());
    }

    public function test_an_ordinary_member_cannot_refuse_a_join_request(): void
    {
        $id = $this->pendingRequest();

        $this->refuse($this->member, $id);

        $this->assertTrue(DB::table('family_user')->where('id', $id)->exists());
    }

    public function test_the_owner_and_an_admin_still_refuse_a_join_request(): void
    {
        $first = $this->pendingRequest();
        $second = $this->pendingRequest();

        $this->refuse($this->owner, $first)->assertOk();
        $this->refuse($this->admin, $second)->assertOk();

        $this->assertFalse(DB::table('family_user')->whereIn('id', [$first, $second])->exists());
    }

    public function test_refusing_never_touches_an_accepted_membership_row(): void
    {
        $accepted = (int) DB::table('family_user')
            ->where('family_id', $this->family->id)->where('user_id', $this->member->id)->value('id');

        $this->refuse($this->owner, $accepted);

        $this->assertSame(0, $this->role($this->member));
    }
}
