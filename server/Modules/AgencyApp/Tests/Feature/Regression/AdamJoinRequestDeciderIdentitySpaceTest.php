<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyJoinRequestController;
use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;

/**
 * "WHO APPROVED THIS JOIN REQUEST" FELL BACK INTO THE APP-USER TABLE.
 *
 * Code under test: Modules/AgencyApp/Http/Controllers/Admin/AgencyJoinRequestController.php,
 * the change_status_admin_id column:
 *
 *     $admin = Admin::find($adminId) ?? User::find($adminId);
 *
 * agency_join_requests.change_status_admin_id has exactly two writers in the
 * tree, this controller's update() and the AgencyControllers twin's, and both
 * write Auth::id(). Inside the panel AuthenticateWeb pins
 * auth.defaults.guard to 'admin' (app/Http/Middleware/AuthenticateWeb.php:167),
 * so that value is an admin_users.id. The app-side decision path,
 * AgencyService::requestAction(), never touches the column at all.
 *
 * So the `?? User::find($adminId)` half resolves an admin_users.id against
 * users - the same two-id-spaces-one-range mistake as 1c0fe00 / 7d87097 - and
 * it fires precisely when the panel account is gone: the audit column then
 * names an unrelated app user, with their avatar and uid, as the person who
 * accepted or denied the request. That is a false attribution on a record that
 * moves a host into an agency.
 *
 * Locked here:
 *   1. a missing panel row never resolves into an app user;
 *   2. the real decider still renders (the audit trail is not blanked);
 *   3. a decider whose id also exists in users still renders as the ADMIN.
 */
class AdamJoinRequestDeciderIdentitySpaceTest extends AgencyRegressionTestCase
{
    private int $collidingId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->collidingId = 1000 + max(
            (int) DB::table('users')->max('id'),
            (int) DB::table('admin_users')->max('id')
        );

        config(['auth.defaults.guard' => 'admin']);
    }

    private function makeAdminRow(?int $forceId, string $label): int
    {
        $row = [
            'email'   => $label,
            'password'   => Hash::make('adam-decider-pwd'),
            'name'       => $label . ' Panel Name',
            'app_id'     => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($forceId !== null) {
            $row['id'] = $forceId;
            DB::table('admin_users')->insert($row);

            return $forceId;
        }

        return (int) DB::table('admin_users')->insertGetId($row);
    }

    private function makeAppUser(int $forceId, string $name): int
    {
        DB::table('users')->insert([
            'id'         => $forceId,
            'name'       => $name,
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $forceId;
    }

    private function insertJoinRequest(int $deciderId): int
    {
        $applicant = (int) DB::table('users')->insertGetId([
            'name'       => 'QA Join Applicant',
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('agency_join_requests')->insertGetId([
            'user_id'                => $applicant,
            'agency_id'              => $this->insertAgency(['name' => 'QA Decider Agency']),
            'status'                 => 1,
            'change_status_admin_id' => $deciderId,
            'created_at'             => now(),
            'updated_at'             => now(),
        ]);
    }

    private function renderGrid(Admin $actor): string
    {
        Auth::guard('admin')->login($actor);
        \Encore\Admin\Facades\Admin::guard()->login($actor);

        $controller = new AgencyJoinRequestController();
        $method = new ReflectionMethod($controller, 'grid');
        $method->setAccessible(true);

        return (string) $method->invoke($controller)->render();
    }

    /** THE FALSE ATTRIBUTION. */
    public function test_a_missing_panel_decider_is_not_resolved_into_an_app_user(): void
    {
        // No admin_users row with this id; a users row that has it.
        $this->makeAppUser($this->collidingId, 'QA Innocent Bystander');
        $this->insertJoinRequest($this->collidingId);

        $viewer = Admin::findOrFail($this->makeAdminRow(null, 'qa_viewer_' . uniqid()));

        $html = $this->renderGrid($viewer);

        $this->assertStringNotContainsString(
            'QA Innocent Bystander',
            $html,
            'an unrelated app user was named as the admin who decided this join request, '
            . 'because change_status_admin_id (an admin_users.id) fell back to User::find()'
        );
    }

    /** CONTROL: the real decider must keep showing. */
    public function test_the_real_panel_decider_still_renders(): void
    {
        $deciderId = $this->makeAdminRow(null, 'qa_decider_' . uniqid());
        $this->insertJoinRequest($deciderId);

        $viewer = Admin::findOrFail($this->makeAdminRow(null, 'qa_viewer_' . uniqid()));

        $html = $this->renderGrid($viewer);

        $this->assertStringContainsString(
            Admin::findOrFail($deciderId)->name,
            $html,
            'the audit column stopped naming the admin who actually decided the request'
        );
    }

    /** CONTROL: on a collision the ADMIN wins, not the app user. */
    public function test_on_a_collision_the_panel_account_is_the_one_rendered(): void
    {
        $this->makeAppUser($this->collidingId, 'QA Colliding App User');
        $this->makeAdminRow($this->collidingId, 'qa_colliding_decider');
        $this->insertJoinRequest($this->collidingId);

        $viewer = Admin::findOrFail($this->makeAdminRow(null, 'qa_viewer_' . uniqid()));

        $html = $this->renderGrid($viewer);

        $this->assertStringContainsString('qa_colliding_decider Panel Name', $html);
        $this->assertStringNotContainsString('QA Colliding App User', $html);
    }
}
