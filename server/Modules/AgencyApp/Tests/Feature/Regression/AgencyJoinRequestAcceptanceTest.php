<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Accepting a join request makes its user a member of its agency, and of that agency only: an acceptance never moves a member between
 * agencies (that is ChangeUsersAgencyAction's). The admin's form judged the status the request HAD (the model's, not the posted one), so a
 * PUT accepting a pending request of a user already in agency A answered 200 and moved him to B (Youssef 11-12); the observer that every
 * acceptance path goes through moved him unchecked. Pinned through the real screen (HTTP) and at the observer.
 */
class AgencyJoinRequestAcceptanceTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agency_join_requests', 'users_joined_agencies'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function signInAsAdmin(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-jra-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA JRA', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // the screen sits behind the agencies switch (web-agency-feature) and the platform admin's rbac: the administrator role, every path
        \Illuminate\Support\Facades\Cache::put('host_agency', 1);
        $role = $this->adminRoleId('administrator');
        $all = (int) DB::table('admin_permissions')->insertGetId(['name' => 'QA JRA all ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $all, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::find($id), 'admin');
        Auth::shouldUse('admin');
    }

    private function request(int $userId, int $agencyId): int
    {
        return (int) DB::table('agency_join_requests')->insertGetId(['user_id' => $userId, 'agency_id' => $agencyId, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** the admin accepts through the screen's own form (PUT), the way its edit page and its grid switch post it */
    private function accept(int $requestId, int $userId, int $agencyId): \Illuminate\Testing\TestResponse
    {
        return $this->put('/admin/agency_join_requests/' . $requestId, ['user_id' => $userId, 'agency_id' => $agencyId, 'status' => 1, '_token' => csrf_token()]);
    }

    private function memberships(int $userId): array
    {
        return DB::table('users_joined_agencies')->where('user_id', $userId)->whereNull('leave_date')->orderBy('agency_id')->pluck('agency_id')->map(fn ($a) => (int) $a)->all();
    }

    public function test_the_admin_accepting_a_pending_request_of_a_member_of_another_agency_moves_nobody(): void
    {
        $this->signInAsAdmin();
        $agencyA = $this->insertAgency(['type' => 1]);
        $agencyB = $this->insertAgency(['type' => 1]);
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['agency_id' => $agencyA, 'type_user' => 1]);
        $request = $this->request($user->id, $agencyB);
        $before = $this->memberships($user->id);

        $response = $this->accept($request, $user->id, $agencyB);

        // the door is open (a 403 would make the rest vacuous: the twin test below accepts through the same door) and nothing breaks
        $this->assertNotContains($response->getStatusCode(), [403, 404, 500], (string) $response->getContent());
        $this->assertSame($agencyA, (int) DB::table('users')->where('id', $user->id)->value('agency_id'), 'the acceptance moved the member to the other agency');
        $this->assertSame(0, (int) DB::table('agency_join_requests')->where('id', $request)->value('status'), 'the request was marked accepted');
        $this->assertSame($before, $this->memberships($user->id), 'a membership row of the other agency was written');
    }

    public function test_the_admin_accepting_a_request_of_a_user_with_no_agency_makes_him_a_member(): void
    {
        $this->signInAsAdmin();
        $agency = $this->insertAgency(['type' => 1]);
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['agency_id' => 0, 'type_user' => 0]);
        $request = $this->request($user->id, $agency);

        $response = $this->accept($request, $user->id, $agency);

        $this->assertSame(1, (int) DB::table('agency_join_requests')->where('id', $request)->value('status'), $response->getStatusCode() . ' ' . json_encode(session('errors')?->toArray()) . ' ' . substr(strip_tags((string) $response->getContent()), 0, 600));
        $this->assertSame($agency, (int) DB::table('users')->where('id', $user->id)->value('agency_id'));
        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('type_user'));
        $this->assertSame([$agency], $this->memberships($user->id));
    }

    /** every other acceptance path (the agency in the app) goes through the observer: it refuses too and writes nothing */
    public function test_the_observer_refuses_an_acceptance_that_would_move_a_member(): void
    {
        $agencyA = $this->insertAgency(['type' => 1]);
        $agencyB = $this->insertAgency(['type' => 1]);
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['agency_id' => $agencyA]);
        $request = AgencyJoinRequest::query()->findOrFail($this->request($user->id, $agencyB));

        try {
            $request->status = 1;
            $request->save();
            $this->fail('the acceptance went through');
        } catch (ValidationException) {
        }

        $this->assertSame($agencyA, (int) DB::table('users')->where('id', $user->id)->value('agency_id'));
        $this->assertSame(0, (int) DB::table('agency_join_requests')->where('id', $request->id)->value('status'));
    }

    public function test_a_user_already_in_an_agency_keeps_their_type(): void
    {
        $this->signInAsAdmin();
        $agencyA = $this->insertAgency(['type' => 1]);
        $agencyB = $this->insertAgency(['type' => 1]);
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['agency_id' => $agencyA, 'type_user' => 2]);

        $this->accept($this->request($user->id, $agencyB), $user->id, $agencyB);

        $this->assertSame(2, (int) DB::table('users')->where('id', $user->id)->value('type_user'), 'A refused acceptance must not re-type the user.');
    }

    /** a request written accepted from the start (the create form offers the status) is refused the same way, nothing is written (Youssef) */
    public function test_a_request_created_accepted_for_a_member_of_another_agency_is_refused(): void
    {
        $agencyA = $this->insertAgency(['type' => 1]);
        $agencyB = $this->insertAgency(['type' => 1]);
        $member = $this->makeUser();
        DB::table('users')->where('id', $member->id)->update(['agency_id' => $agencyA]);
        $free = $this->makeUser();
        DB::table('users')->where('id', $free->id)->update(['agency_id' => 0]);

        try {
            AgencyJoinRequest::query()->create(['user_id' => $member->id, 'agency_id' => $agencyB, 'status' => 1]);
            $this->fail('the request was written accepted');
        } catch (ValidationException) {
        }
        $this->assertSame(0, DB::table('agency_join_requests')->where('user_id', $member->id)->count());
        $this->assertSame($agencyA, (int) DB::table('users')->where('id', $member->id)->value('agency_id'));

        // the same agency, a user with no agency and a pending request are no move: written as before
        AgencyJoinRequest::query()->create(['user_id' => $member->id, 'agency_id' => $agencyA, 'status' => 1]);
        AgencyJoinRequest::query()->create(['user_id' => $free->id, 'agency_id' => $agencyB, 'status' => 1]);
        AgencyJoinRequest::query()->create(['user_id' => $member->id, 'agency_id' => $agencyB, 'status' => 0]);
        $this->assertSame(3, DB::table('agency_join_requests')->whereIn('user_id', [$member->id, $free->id])->count());
    }

    /** the admin's create form writes a pending request whatever the post says, and offers no status: acceptance is an edit (coordinator 11-13) */
    public function test_the_admin_create_form_writes_a_pending_request_and_offers_no_status(): void
    {
        $this->signInAsAdmin();
        $agency = $this->insertAgency(['type' => 1]);
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['agency_id' => 0, 'type_user' => 0]);

        $page = $this->get('/admin/agency_join_requests/create');
        $this->assertSame(200, $page->getStatusCode(), substr(strip_tags((string) $page->getContent()), 0, 300));
        $this->assertStringNotContainsString('name="status"', (string) $page->getContent(), 'the create form offers a status');

        $response = $this->post('/admin/agency_join_requests', ['user_id' => $user->id, 'agency_id' => $agency, 'status' => 1, '_token' => csrf_token()]);

        $this->assertNotContains($response->getStatusCode(), [403, 404, 500], (string) $response->getContent());
        $row = DB::table('agency_join_requests')->where('user_id', $user->id)->where('agency_id', $agency)->first();
        $this->assertNotNull($row, 'the create wrote no request: the door is shut and the rest proves nothing');
        $this->assertSame(0, (int) $row->status, 'a new request was written accepted');
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('agency_id'));
        $this->assertSame([], $this->memberships($user->id), 'a membership row was written for a request that is pending');
    }

    /** a request another code writes accepted makes its user a member exactly as an acceptance does: never a membership with no agency_id */
    public function test_a_request_written_accepted_makes_its_user_a_member(): void
    {
        $agency = $this->insertAgency(['type' => 1]);
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['agency_id' => 0, 'type_user' => 0]);

        AgencyJoinRequest::query()->create(['user_id' => $user->id, 'agency_id' => $agency, 'status' => 1]);

        $this->assertSame($agency, (int) DB::table('users')->where('id', $user->id)->value('agency_id'), 'the accepted request left its user out of the agency');
        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('type_user'));
    }

    /**
     * A query-builder update (`where(...)->update(['status' => 1])`) skips the observer and its refusal (Youssef): no code accepts requests
     * that way - each acceptance saves its model. Pinned on the source: a mass update of agency_join_requests that sets the status to accepted.
     */
    public function test_no_code_accepts_join_requests_with_a_mass_update(): void
    {
        $found = [];
        foreach (['app', 'Modules'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace(chr(92), '/', $file->getPathname());
                if (! str_ends_with($path, '.php') || preg_match('~/(Tests|Database)/~', $path) === 1) {
                    continue;
                }
                $source = (string) file_get_contents($path);
                if (! str_contains($source, 'AgencyJoinRequest') && ! str_contains($source, 'agency_join_requests')) {
                    continue;
                }
                // a statement that names the model or the table and runs a builder update setting status to 1 / '1' / true
                if (preg_match_all('/(AgencyJoinRequest::|[\'"]agency_join_requests[\'"])[^;]*?->\s*update\(\s*\[[^;]*?[\'"]status[\'"]\s*=>\s*(1\b|[\'"]1[\'"]|true\b)/is', $source, $m) > 0) {
                    $found[] = substr($path, strlen(str_replace(chr(92), '/', base_path())) + 1);
                }
            }
        }

        $this->assertSame([], $found, "join requests accepted by a mass update (the observer never runs):\n" . implode("\n", $found));
    }
}
