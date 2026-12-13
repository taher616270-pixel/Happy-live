<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#115.
 *
 * Any app user names their agency through POST /api/create-agency (the name is
 * only 'required') and it is stored as typed. The request grid printed
 * <span>$name</span> from $this->name, so the name ran as markup in
 * /admin/request-agencies for the admin reviewing the request.
 *
 * The permission rows are asserted, never created.
 */
class AgencyRequestNameXssTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PAYLOAD = '<img src=x onerror=document.title=115>';

    public function test_the_request_grid_prints_an_agency_name_as_text(): void
    {
        Cache::put('host_agency', 1);
        DB::table('app_features')->where('slug', 'agencies')->update(['status' => 1]);

        $actor = $this->employeeHolding(['browse-request-agencies']);
        $agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => self::PAYLOAD, 'app_owner_id' => null, 'type' => 1, 'status' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('additional_infos')->insert([
            'agency_id' => $agencyId, 'status' => 0, 'country' => 'QA', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAs($actor, 'admin')->get('/admin/request-agencies')->assertOk()->getContent();

        $this->assertStringContainsString('document.title=115', $html, 'the request under test is not on the page');
        $this->assertDoesNotMatchRegularExpression(
            '/<img[^>]*\sonerror\s*=\s*["\']?document\.title=115/i',
            $html,
            'an app user\'s agency name ran as markup in the admin panel'
        );
    }

    /**
     * The display() argument is not escaped either: Column::fill() hands the
     * callback $this->original, the raw value, and only columns WITHOUT a
     * display() get htmlentities(). Here the agency name reaches the page as
     * that argument.
     */
    public function test_the_join_request_grid_prints_the_agency_name_argument_as_text(): void
    {
        Cache::put('host_agency', 1);

        $actor = $this->employeeHolding(['browse-agencies-join-requests']);
        $agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => self::PAYLOAD, 'app_owner_id' => null, 'type' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $userId = (int) DB::table('users')->insertGetId([
            'name' => 'karim-join-' . uniqid(), 'uid' => '5' . random_int(10000000, 99999999),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('agency_join_requests')->insert([
            'user_id' => $userId, 'agency_id' => $agencyId, 'status' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAs($actor, 'admin')->get('/admin/agency_join_requests')->assertOk()->getContent();

        $this->assertStringContainsString('document.title=115', $html, 'the request under test is not on the page');
        $this->assertDoesNotMatchRegularExpression(
            '/<img[^>]*\sonerror\s*=\s*["\']?document\.title=115/i',
            $html,
            'an agency name passed as the display() argument ran as markup'
        );
    }

    private function employeeHolding(array $slugs): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'karim-agxss-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Karim agxss ' . $suffix,
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('karim-agxss-' . $suffix);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($permissionId, "{$slug} has no admin_permissions row: the gate is unreachable for everyone");

            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return Admin::find($adminId);
    }
}
