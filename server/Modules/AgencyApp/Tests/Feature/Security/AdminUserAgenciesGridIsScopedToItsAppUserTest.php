<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Modules\AgencyApp\Http\Controllers\Admin\AdminUsersController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#100 (review follow-up, LOW).
 *
 * AdminUsersController::agencies() renders "the agencies this manager account
 * holds" on /admin/admin-users/{id}. It filtered on
 * `where('agency_manger_id', $AdmenUser->app_id)`, and admin_users.app_id is a
 * NULLABLE varchar: a manager row that was never linked to an app user handed
 * where() a NULL, which Eloquent compiles to `agency_manger_id IS NULL` - the
 * condition every ownerless agency satisfies. The screen answered "you run all
 * of these" (82 rows on the test database of the review) instead of "you run
 * nothing". A missing admin_users row was worse: $AdmenUser->app_id on null
 * threw, or under the old model behaviour produced the same NULL.
 *
 * Since 2026_09_18_030000 agency_manger_id mirrors app_owner_id, so NULL there
 * means exactly "nobody owns this agency" - it is a real and permanent state
 * (the 2026-09-01 vacant-seat directive), not an edge case that will disappear.
 *
 * The grid's own query is exercised, not the rendered HTML: the leak is in the
 * filter, and buildData() is the same call the page makes.
 */
class AdminUserAgenciesGridIsScopedToItsAppUserTest extends TestCase
{
    use DatabaseTransactions;

    private int $ownerlessOne;

    private int $ownerlessTwo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerlessOne = $this->makeAgency('QA 100 ownerless one');
        $this->ownerlessTwo = $this->makeAgency('QA 100 ownerless two');
    }

    public function test_a_manager_row_with_no_app_user_is_shown_no_agency_at_all(): void
    {
        $adminId = $this->makeAdminUser(null);

        $this->assertSame([], $this->agencyIdsFor($adminId));
    }

    public function test_a_manager_row_whose_app_id_is_blank_is_shown_no_agency_at_all(): void
    {
        $adminId = $this->makeAdminUser('');

        $this->assertSame([], $this->agencyIdsFor($adminId));
    }

    public function test_an_admin_user_id_that_does_not_exist_is_shown_no_agency_at_all(): void
    {
        $missing = ((int) DB::table('admin_users')->max('id')) + 1000;

        $this->assertSame([], $this->agencyIdsFor($missing));
    }

    public function test_a_linked_manager_is_shown_their_own_agency_and_no_other(): void
    {
        $owned = $this->makeAgency('QA 100 owned');
        $ownerId = $this->makeUser('QA 100 owner');
        DB::table('agencies')->where('id', $owned)
            ->update(['app_owner_id' => $ownerId, 'agency_manger_id' => $ownerId]);

        $adminId = $this->makeAdminUser((string) $ownerId);

        $ids = $this->agencyIdsFor($adminId);

        $this->assertSame([$owned], $ids);
        $this->assertNotContains($this->ownerlessOne, $ids);
        $this->assertNotContains($this->ownerlessTwo, $ids);
    }

    /** The rows the grid on /admin/admin-users/{id} would list. */
    private function agencyIdsFor(int $adminUserId): array
    {
        $method = new ReflectionMethod(AdminUsersController::class, 'agencies');
        $method->setAccessible(true);

        $grid = $method->invoke(new AdminUsersController(), $adminUserId);

        return collect($grid->model()->buildData())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
    }

    /** Ownerless by default: app_owner_id and its mirror both NULL. */
    private function makeAgency(string $name): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type'       => 1,
            'owner_id'   => 0,
            'name'       => $name,
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeUser(string $label): int
    {
        return (int) DB::table('users')->insertGetId([
            'name'       => $label,
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeAdminUser(?string $appId): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email'   => 'qa100-grid-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA 100 manager',
            'type'       => 'employee',
            'app_id'     => $appId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
