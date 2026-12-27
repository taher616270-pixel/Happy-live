<?php

namespace Modules\AgencyApp\Tests\Feature;

use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Repositories\AgencyRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression guard for B3: AgencyRepository::members() hard-coded paginate(20) and
 * ignored the page argument, so every page returned the SAME first 20 rows. The
 * Flutter list appends pages, so members appeared duplicated as the user scrolled.
 *
 * The fix threads ($perPage, $page) through controller -> service -> repository and
 * adds a stable secondary order (users.id) so pages never overlap.
 *
 * Its own agency and members, written inside the test's transaction: it used to clone the first user and agency of the database and skipped
 * on an empty one (the CI database starts empty, and a skip fails the run).
 */
class AgencyMembersPaginationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_members_pages_are_disjoint_and_carry_pagination_metadata(): void
    {
        $agencyId = (int) DB::table('agencies')->insertGetId(['name' => 'TST-AGENCY-' . uniqid(), 'type' => 1, 'app_owner_id' => null, 'created_at' => now(), 'updated_at' => now()]);

        $perPage = 2;
        $memberCount = 5; // > 2 pages worth at perPage = 2
        for ($i = 0; $i < $memberCount; $i++) {
            User::factory()->create(['uid' => 'TSTM' . random_int(10000000, 99999999), 'agency_id' => $agencyId]);
        }

        $agency = Agency::withoutGlobalScopes()->find($agencyId);
        $repo = new AgencyRepository();

        $page1 = $repo->members($agency, $perPage, 1);
        $page2 = $repo->members($agency, $perPage, 2);

        $this->assertInstanceOf(LengthAwarePaginator::class, $page1);

        // Metadata reflects the requested page, not a hard-coded first page.
        $this->assertEquals(1, $page1->currentPage());
        $this->assertEquals(2, $page2->currentPage());
        $this->assertEquals($perPage, $page1->perPage());
        $this->assertEquals($memberCount, $page1->total(), 'every member of the agency is counted');

        $ids1 = collect($page1->items())->pluck('id')->all();
        $ids2 = collect($page2->items())->pluck('id')->all();

        // The core B3 assertion: no row appears on both pages.
        $this->assertEmpty(
            array_intersect($ids1, $ids2),
            'members() returned overlapping rows across pages — B3 regression'
        );
        // And no duplicates within a single page either.
        $this->assertSameSize($ids1, array_unique($ids1));
        $this->assertCount($perPage, $ids2);
    }
}
