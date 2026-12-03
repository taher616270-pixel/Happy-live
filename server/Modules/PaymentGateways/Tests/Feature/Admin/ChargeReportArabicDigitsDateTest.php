<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * A date typed with Arabic-Indic digits (٢٠٢٦-٠٢-٠٥) in the filter of a charge report: the page answers 200 and shows the same rows as the same date in
 * Western digits. The filters call UserCommon::arabicToEnglishNumbers; when the base removed it every report with a date answered 500.
 */
class ChargeReportArabicDigitsDateTest extends TestCase
{
    use DatabaseTransactions, FillsRows, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();
        Cache::put('host_agency', 1);

        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-ardigits-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA digits', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $country = $this->fillRow('countries', ['name' => 'QAAR-' . uniqid(), 'e_name' => 'QAAR-EN-' . uniqid(), 'status' => '1']);
        $user = $this->fillRow('users', ['name' => 'QAAR-USER', 'uid' => (string) random_int(730000000, 739999999), 'country_id' => $country]);
        $this->fillRow('charges', [
            'charger_id' => 0, 'charger_type' => 'dash', 'user_id' => $user, 'user_type' => 'user', 'amount' => '321.00', 'usd' => '3.21',
            'created_at' => '2026-02-10 12:00:00', 'updated_at' => '2026-02-10 12:00:00',
        ]);
    }

    public function test_a_range_typed_in_arabic_digits_answers_200_and_shows_what_the_same_range_in_western_digits_shows(): void
    {
        $arabic = $this->get('/admin/charges-reports?from_date=' . rawurlencode('٢٠٢٦-٠٢-٠٥') . '&to_date=' . rawurlencode('٢٠٢٦-٠٢-٢٠'))->assertOk()->getContent();
        $western = $this->get('/admin/charges-reports?from_date=2026-02-05&to_date=2026-02-20')->assertOk()->getContent();

        $this->assertStringContainsString('QAAR-USER', $western, 'the fixture row is in the range');
        $this->assertStringContainsString('QAAR-USER', $arabic, 'the Arabic digits were not read as the same dates');
    }

    public function test_the_charge_details_filter_reads_arabic_digits_too(): void
    {
        // this grid's date filters are the ones that call UserCommon::arabicToEnglishNumbers
        $arabic = $this->get('/admin/charges-details?from_date=' . rawurlencode('٢٠٢٦-٠٢-٠٥') . '&to_date=' . rawurlencode('٢٠٢٦-٠٢-٢٠'))->assertOk()->getContent();
        $western = $this->get('/admin/charges-details?from_date=2026-02-05&to_date=2026-02-20')->assertOk()->getContent();

        $this->assertStringContainsString('QAAR-USER', $western, 'the fixture row is in the range');
        $this->assertStringContainsString('QAAR-USER', $arabic, 'the Arabic digits were not read as the same dates');
    }

    public function test_one_date_in_arabic_digits_is_read_too(): void
    {
        $this->get('/admin/charges-reports?from_date=' . rawurlencode('٢٠٢٦-٠٢-٠٥'))->assertOk();
        $this->get('/admin/charges-reports?to_date=' . rawurlencode('٢٠٢٦-٠٢-٢٠'))->assertOk();
    }
}
