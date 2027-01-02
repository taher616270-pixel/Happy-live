<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Repositories\FamilyUserRepository;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * FamilyUserRepository::roleOf is the one place that turns a family_user row into a role for the permission policy
 * (remove_user, take_action).
 *
 * Only an ACCEPTED row (status 1) is a role: a join request that is still waiting (status 0) carries a user_type
 * column too, and is none. This asserts the repository directly, so it fails even if every caller is guarded by
 * something else.
 */
class FamilyUserRoleOfTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('This guard measures a real schema; it needs the MySQL test DB.');
        }

        $owner = $this->appUser();
        $this->family = Family::query()->create([
            'name' => 'roleof-' . uniqid(),
            'introduce' => 'x',
            'notice' => 'y',
            'user_id' => $owner->id,
            'num' => 20,
            'image' => '',
        ]);
        $this->join($owner, 2, 1);
    }

    private function join(User $user, int $type, int $status): void
    {
        FamilyUser::query()->create([
            'user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => $status,
        ]);
    }

    private function roleOf(User $user): ?int
    {
        return app(FamilyUserRepository::class)->roleOf($this->family->id, $user->id);
    }

    public function test_an_accepted_row_gives_its_role(): void
    {
        $member = $this->appUser();
        $admin = $this->appUser();
        $this->join($member, 0, 1);
        $this->join($admin, 1, 1);

        $this->assertSame(0, $this->roleOf($member));
        $this->assertSame(1, $this->roleOf($admin));
    }

    public function test_the_owner_row_is_role_two(): void
    {
        $this->assertSame(2, $this->roleOf(User::query()->findOrFail($this->family->user_id)));
    }

    public function test_a_pending_row_is_no_role_whatever_its_user_type(): void
    {
        foreach ([0, 1, 2] as $type) {
            $applicant = $this->appUser();
            $this->join($applicant, $type, 0);

            $this->assertNull($this->roleOf($applicant), "a pending row with user_type $type was read as a role");
        }
    }

    public function test_someone_outside_the_family_has_no_role(): void
    {
        $this->assertNull($this->roleOf($this->appUser()));
    }

    public function test_an_accepted_row_in_another_family_is_no_role_here(): void
    {
        $other = Family::query()->create([
            'name' => 'other-' . uniqid(), 'introduce' => 'x', 'notice' => 'y',
            'user_id' => $this->appUser()->id, 'num' => 20, 'image' => '',
        ]);
        $user = $this->appUser();
        FamilyUser::query()->create([
            'user_id' => $user->id, 'family_id' => $other->id, 'user_type' => 1, 'status' => 1,
        ]);

        $this->assertNull($this->roleOf($user));
    }
}
