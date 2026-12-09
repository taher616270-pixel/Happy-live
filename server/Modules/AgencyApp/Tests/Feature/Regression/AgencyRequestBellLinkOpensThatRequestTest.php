<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Admin\Support\AdminNotificationLinks;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The staff bell row of a new agency request (agencies.creation_request, link `agency_request`) opens admin/request-agencies?id=<agency>
 * (Ziad's review of d72472aece). The grid had no `id` filter (the panel turns the library's default one off for every grid), so the link
 * opened the whole list of pending requests. The employee holds the screen's permission only, no '*'.
 */
class AgencyRequestBellLinkOpensThatRequestTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function pendingRequest(string $name): int
    {
        $agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => $name, 'app_owner_id' => null, 'type' => 1, 'status' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('additional_infos')->insert(['agency_id' => $agencyId, 'status' => 0, 'country' => 'QA', 'created_at' => now(), 'updated_at' => now()]);

        return $agencyId;
    }

    private function employee(): Admin
    {
        $suffix = uniqid();
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-bell-' . $suffix, 'password' => bcrypt('x'), 'name' => 'QA bell ' . $suffix, 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-bell-' . $suffix);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', 'browse-request-agencies')->value('id');
        $this->assertNotNull($permissionId, 'browse-request-agencies has no admin_permissions row');
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    /** RED on d72472aece: the page the link opens lists the other pending request too */
    public function test_the_bell_link_opens_the_request_it_names_and_no_other(): void
    {
        Cache::put('host_agency', 1);
        DB::table('app_features')->where('slug', 'agencies')->update(['status' => 1]);
        $named = 'QA-BELL-NAMED-' . uniqid();
        $other = 'QA-BELL-OTHER-' . uniqid();
        $agencyId = $this->pendingRequest($named);
        $this->pendingRequest($other);

        $link = AdminNotificationLinks::tryFrom('agency_request');
        $this->assertNotNull($link, 'the agencies register the agency_request link');
        $url = $link->url(['agency_id' => $agencyId]);
        $this->assertStringEndsWith('/admin/request-agencies?id=' . $agencyId, $url);

        $actor = $this->employee();
        // the control: without the id the list has both requests
        $all = $this->actingAs($actor, 'admin')->get('/admin/request-agencies')->assertOk()->getContent();
        $this->assertStringContainsString($named, $all);
        $this->assertStringContainsString($other, $all);

        $html = $this->actingAs($actor, 'admin')->get($url)->assertOk()->getContent();
        $this->assertStringContainsString($named, $html, 'the request the bell names is not on the page');
        $this->assertStringNotContainsString($other, $html, 'the page the bell opens lists another request');
    }
}
