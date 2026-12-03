<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * "ID: 2" / "UID: 123" in an Arabic page: the words are isolated in a bdi of their own direction and the number in a left-to-right bdi, so it
 * never turns into "2 :ID". Every place of this feature that prints such a line does it the same way (the grid cell GridCells::person and the
 * lines written by hand in the agency list and the region charge reports), and the value is escaped.
 */
class IdsKeepTheirOrderInArabicTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_the_person_cell_isolates_the_caption_and_its_number(): void
    {
        app()->setLocale('ar');

        $html = GridCells::person('أحمد', 'UID: 1234567');

        $this->assertStringContainsString('<bdi dir="auto">UID: <bdi dir="ltr">1234567</bdi></bdi>', $html);
    }

    public function test_the_person_cell_escapes_the_value_and_keeps_a_caption_without_a_number_whole(): void
    {
        $html = GridCells::person('x', 'UID: <script>alert(1)</script>');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('<bdi dir="ltr">&lt;script&gt;', $html);

        $plain = GridCells::person('x', 'Coins');
        $this->assertStringContainsString('<bdi dir="auto">Coins</bdi>', $plain);
        $this->assertStringNotContainsString('<bdi dir="ltr">', $plain);
    }

    public function test_the_users_charge_report_row_prints_its_uid_isolated(): void
    {
        $user = User::query()->first() ?? User::factory()->create();
        app()->setLocale('ar');

        $html = view('payment_gateways::report.usersCharge', ['user' => $user])->render();

        $this->assertStringContainsString('<bdi dir="auto">UID: <bdi dir="ltr">' . e((string) ($user->uid ?? 0)) . '</bdi></bdi>', $html);
    }

    public function test_the_charge_agencies_list_prints_the_agency_id_isolated_in_arabic(): void
    {
        $owner = User::query()->first() ?? User::factory()->create();
        $agency = ShippingAgency::forceCreate(['name' => 'QA ids agency', 'app_owner_id' => $owner->id, 'status' => 1, 'coins' => 0, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-ids-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA IDS', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        $html = (string) $this->actingAs(Admin::find($adminId), 'admin')->get('/admin/charges?locale=ar')->getContent();

        $this->assertMatchesRegularExpression("#<bdi dir=[\"']auto[\"']>ID: <bdi dir=[\"']ltr[\"']>{$agency->id}</bdi></bdi>#", $html);
    }

    public function test_the_region_charge_reports_print_no_id_line_by_hand(): void
    {
        // the receiver and creator cells use GridCells::person, whose isolated ID line the test above reads from the rendered page
        $region = (string) file_get_contents(base_path('Modules/PaymentGateways/Admin/Controllers/AdminRegionChargeController.php'));

        $this->assertDoesNotMatchRegularExpression('#U?ID: <|<bdi#', $region, 'a hand-written ID line');
        $this->assertSame(5, substr_count($region, 'GridCells::person('), 'the region, agency, sub area manager, country and creator cells');
    }
}
