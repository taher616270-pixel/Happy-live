<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Mariam's review of 1.8.26: the panel's guards of year / month had no test. A year or month that is not one, on the agencies wallet,
 * the reports, the user report, target earnings and the agency profile, is dropped with a word to the admin - the page answers, and
 * request('month') below it reads nothing; a real year stays when only the month is bad. The four exports go back with the word and
 * download nothing. The admin holds every permission (a refusal inside Pjax exits the process).
 */
class AgencyPanelMonthGuardsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $agency;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The panel screens need the MySQL schema.');
        }
        Cache::put('host_agency', 1);
        Cache::put('agencies', 1);

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-month-guard-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-MonthGuard', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $this->agency = (int) DB::table('agencies')->insertGetId(['type' => 1, 'owner_id' => 0, 'name' => 'QA Guard Agency', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return iterable<string, array{0:string}> the four exports */
    public static function exports(): iterable
    {
        yield 'the users salary export' => ['/admin/custom-export-users'];
        yield 'the agency report export' => ['/admin/agency-export-report'];
        yield 'the users wallet export' => ['/admin/wallet-export-users'];
        yield 'the agencies wallet export' => ['/admin/wallet-export-agency'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('exports')]
    public function test_an_export_of_a_month_that_is_not_one_goes_back_and_downloads_nothing(string $uri): void
    {
        $response = $this->from('/admin/agency-wallets')->get($uri . '?year=2026&month=13');

        $response->assertRedirect('/admin/agency-wallets');
        $this->assertStringNotContainsString('attachment', (string) $response->headers->get('content-disposition'), 'no file goes out');
    }

    /** @return iterable<string, array{0:string}> the screens that read a month filter */
    public static function screens(): iterable
    {
        yield 'the agencies wallet' => ['/admin/agency-wallets'];
        yield 'the reports' => ['/admin/reports'];
        yield 'the user report' => ['/admin/report_user'];
        yield 'target earnings' => ['/admin/target-earnings'];
        yield 'the agency profile' => ['/admin/agencies/profile/{agency}'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_a_screen_answers_a_month_that_is_not_one_and_reads_none_below(string $uri): void
    {
        $uri = str_replace('{agency}', (string) $this->agency, $uri);

        // dropped is gone, not null: a key kept as null reads null through request('month', now()->month) (Mariam's review of 1.8.27)
        $this->get($uri . '?month=1%20OR%201%3D1')->assertOk();
        $this->assertFalse(request()->has('month'), 'the bad month is dropped before any reader below');
        $this->assertSame('default', request('month', 'default'), 'a reader below reads its own default');
        $this->assertArrayNotHasKey('month', request()->query());

        $this->get($uri . '?year=2026&month=13')->assertOk();
        $this->assertFalse(request()->has('month'));
        $this->assertSame('2026', (string) request('year'), 'a real year stays when only the month is bad');

        $this->get($uri . '?year=abcd&month=4')->assertOk();
        $this->assertFalse(request()->has('year'));
        $this->assertSame('default', request('year', 'default'));
        $this->assertSame('4', (string) request('month'), 'and a real month stays when only the year is bad');
    }

    /**
     * Mariam's review of 1.8.27: a month that is not one shows this month's rows on the reports. (The reports read the request() helper,
     * which answers its default for a null too, so the null 1.8.27 kept did not reach them; $request->input('month', ...) and has() did -
     * test_a_screen_answers_... pins those. This pins the rows themselves.)
     */
    public function test_the_reports_show_this_months_rows_for_a_month_that_is_not_one(): void
    {
        $user = (int) DB::table('users')->insertGetId([
            'name' => 'QA Guard Host', 'uid' => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10), 'status' => 1, 'agency_id' => $this->agency,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_target')->insert([
            'user_id' => $user, 'agency_id' => $this->agency, 'add_month' => now()->month, 'add_year' => now()->year, 'user_diamonds' => 8765432,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_target_earnings')->insert([
            'user_id' => $user, 'user_agency_id' => $this->agency, 'month' => now()->month, 'year' => now()->year, 'earning_usd' => 123.45,
            'is_paid' => 0, 'target_diamonds' => 9876543, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['', '&month=13', '&month=1%20OR%201%3D1', '&year=abcd'] as $bad) {
            $hosts = $this->get("/admin/reports?name=users&id={$user}{$bad}")->assertOk();
            $hosts->assertSee('<span>8765432</span>', false)->assertSee('<span>123.45</span>', false);

            $agencies = $this->get("/admin/reports?name=agencies&id={$this->agency}{$bad}")->assertOk();
            $agencies->assertSee('9876543', false);
        }
    }

    /** the platform's agency profile keys its month caches with the checked numbers: month=04 is month 4, one key (Mariam's KeyPinTest) */
    public function test_the_agency_profile_keys_its_caches_with_the_checked_month(): void
    {
        Cache::flush();
        Cache::put('host_agency', 1);
        Cache::put('agencies', 1);

        $this->get("/admin/agencies/profile/{$this->agency}?month=04&year=2026")->assertOk();

        $this->assertTrue(Cache::has("agency_{$this->agency}_stars_4_2026"));
        $this->assertFalse(Cache::has("agency_{$this->agency}_stars_04_2026"), 'no second key for the same month');
    }

    /** the profile's gift tab filters are text: a date that is not one or a uid[] is no filter, not a 500 */
    public function test_the_agency_profile_answers_a_gift_filter_that_is_not_one(): void
    {
        foreach (['?start_at=zzz&end_at=zzz', '?start_at=2026-13-45&end_at=2026-01-01', '?uid[]=1', '?start_at[]=1&end_at[]=2', '?tab[]=x', '?tab=', '?start_at=2026-04-01&end_at=2026-04-30&uid=1', '?members_page[]=1&gift_page=x&uid=1'] as $q) {
            $html = (string) $this->get("/admin/agencies/profile/{$this->agency}{$q}")->assertOk()->getContent();
            $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, $q);
        }
        $this->assertFalse(request()->has('gift_page'), 'a page that is not one is dropped');
        $this->assertSame('1', (string) request('uid'), 'a real uid stays');
    }
}
