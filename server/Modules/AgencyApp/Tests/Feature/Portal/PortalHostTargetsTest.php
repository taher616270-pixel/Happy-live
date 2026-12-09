<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Hesham's regions spec (1112, section 3), owner 2026-11-11: the country and the region see the hosts' targets and no money (the BD reads
 * his in the app, BdInTheAppTest). One screen per portal (country/host-targets, region/host-targets): a country sees the targets booked
 * under its agencies and not another country's, a region its countries'; and the table carries the hours, the days, the achieved diamonds
 * and the level, never an amount of money (the rows below hold dollars the page must not print).
 */
class PortalHostTargetsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const MONEY_WORD = '/usd|dollar|balance|salary|earning|wallet|profit|\$/i';

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('host_agency', 1);

        foreach (['A', 'B'] as $tag) {
            $this->ids['country' . $tag] = (int) DB::table('countries')->insertGetId(['name' => 'QA-PHT-' . $tag . uniqid(), 'e_name' => 'QA-PHT-EN-' . $tag . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
            $this->ids['bd' . $tag] = (int) DB::table('admin_users')->insertGetId([
                'email' => 'qa-pht-bd-' . $tag . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA PHT BD ' . $tag, 'type' => 'bd',
                'country_id' => $this->ids['country' . $tag], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->ids['agency' . $tag] = (int) DB::table('agencies')->insertGetId([
                'name' => 'QA-PHT-AGENCY-' . $tag, 'type' => 1, 'country_id' => $this->ids['country' . $tag], 'bd_id' => $this->ids['bd' . $tag],
                'coins' => 0, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->ids['host' . $tag] = (int) DB::table('users')->insertGetId([
                'name' => 'QA-PHT-HOST-' . $tag, 'uid' => (string) random_int(10000000, 99999999), 'country_id' => $this->ids['country' . $tag],
                'agency_id' => $this->ids['agency' . $tag], 'is_host' => 1, 'type_user' => \Modules\AgencyApp\Support\UserHostType::HOST,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('user_target_earnings')->insert([
                'user_id' => $this->ids['host' . $tag], 'user_agency_id' => $this->ids['agency' . $tag], 'month' => (int) now()->month, 'year' => (int) now()->year,
                'hours' => 7, 'days' => 3, 'diamond' => 0, 'achieved_diamond' => $tag === 'A' ? 4321 : 8765,
                'earning_usd' => '987.6500', 'agency_earning_usd' => '543.2100', 'bd_commission_usd' => '321.0900', 'app_profit' => '777.7700',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function account(string $type, ?int $countryId = null, ?int $id = null): Admin
    {
        $id ??= (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-pht-' . $type . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA PHT ' . $type, 'type' => $type,
            'country_id' => $countryId ?? 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($type === 'region') {
            $region = DB::table('regions')->insertGetId(['name' => 'QA-PHT-R-' . uniqid(), 'manager_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('region_countries')->insert(['region_id' => $region, 'country_id' => $this->ids['countryA'], 'created_at' => now(), 'updated_at' => now()]);
        }
        $role = $this->adminRoleId('qa-pht-' . $type . uniqid(), ['name' => 'QA PHT ' . $type]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-host', 'browse-agencies'] as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    /** the rows of the screen's table, as text (the page around it - menus, styles - is not the screen) */
    private function rows(string $uri, Admin $as): array
    {
        $response = $this->actingAs($as, 'admin')->get($uri);
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $response->getContent());
        $xpath = new \DOMXPath($dom);
        $tables = $xpath->query('//table');
        $this->assertGreaterThan(0, $tables->length, "{$uri} draws a table");

        $out = ['head' => [], 'body' => []];
        foreach ($tables as $table) {
            foreach ($xpath->query('.//th', $table) as $th) {
                $out['head'][] = trim($th->textContent);
            }
            foreach ($xpath->query('.//tbody//tr', $table) as $tr) {
                $out['body'][] = preg_replace('/\s+/', ' ', trim($tr->textContent));
            }
        }

        return $out;
    }

    private function assertShowsOnly(array $rows, string $sees, string $doesNotSee, string $who): void
    {
        $text = implode(' | ', $rows['body']);
        $this->assertStringContainsString('QA-PHT-HOST-' . $sees, $text, "{$who} sees its host");
        $this->assertStringNotContainsString('QA-PHT-HOST-' . $doesNotSee, $text, "{$who} sees a host out of its scope");
        $this->assertStringContainsString($sees === 'A' ? '4321' : '8765', $text, "{$who} sees the achieved diamonds");
    }

    /** an amount as a figure of its own: no digit right before or after it (a raw 987.6500 is still caught, the digits inside user id 80177754 are not) */
    private static function amountPattern(string $amount): string
    {
        return '/(?<!\d)' . preg_quote($amount, '/') . '(?!\d)/';
    }

    private function assertNoMoney(array $rows, string $who): void
    {
        foreach ($rows['head'] as $th) {
            $this->assertDoesNotMatchRegularExpression(self::MONEY_WORD, $th, "{$who}: a money column «{$th}»");
        }
        foreach (['987.65', '543.21', '321.09', '777.77', '987', '543', '321.0', '777'] as $amount) {
            // the amount as a figure of its own: a random user id (80177754) may hold the digits of an amount (777) inside a longer number
            $this->assertDoesNotMatchRegularExpression(self::amountPattern($amount), implode(' | ', $rows['body']), "{$who} prints the amount {$amount}");
        }
    }

    public function test_the_amount_pattern_catches_a_raw_amount_and_not_the_digits_of_an_id(): void
    {
        $this->assertSame(1, preg_match(self::amountPattern('777'), 'x | 777.7700 | y'));
        $this->assertSame(1, preg_match(self::amountPattern('987'), 'x | 987.6500 | y'));
        $this->assertSame(0, preg_match(self::amountPattern('777'), 'x | 80177754 | y'));
    }

    /** RED on agencies 1.7.5: there was no such screen (404) */
    public function test_a_country_sees_the_targets_of_its_agencies_and_no_money(): void
    {
        $rows = $this->rows('/country/host-targets', $this->account('country', $this->ids['countryA']));
        $this->assertShowsOnly($rows, 'A', 'B', 'the country of A');
        $this->assertNoMoney($rows, 'the country');

        $rows = $this->rows('/country/host-targets', $this->account('country', $this->ids['countryB']));
        $this->assertShowsOnly($rows, 'B', 'A', 'the country of B');
    }

    /** RED on agencies 1.7.5: there was no such screen (404) */
    public function test_a_region_sees_the_targets_of_its_countries_and_no_money(): void
    {
        $rows = $this->rows('/region/host-targets', $this->account('region'));
        $this->assertShowsOnly($rows, 'A', 'B', 'the region over A');
        $this->assertNoMoney($rows, 'the region');
    }

    /** RED on agencies 1.7.5: no sidebar entry, and no 'agency' in the scoped models of the one panel */
    public function test_the_screen_is_in_the_sidebars_and_an_agency_is_a_scoped_model(): void
    {
        $menu = \App\Admin\Support\PanelSlots::all('portal.menu');
        foreach (['country/host-targets', 'region/host-targets'] as $key) {
            $this->assertArrayHasKey($key, $menu, "{$key} is not in its portal's sidebar");
        }
        $agency = \App\Support\Scope\ScopedModels::all()['agency'] ?? null;
        $this->assertNotNull($agency, 'the agency is not a scoped model');
        $this->assertSame(\Modules\AgencyApp\Entities\Agency::class, $agency['model']);
        $this->assertSame('country_id', $agency['column']);
    }

    /** Karam (11-12): the screen reads no amount of money at all - no query of the page names a money column of the targets */
    public function test_the_screen_selects_no_money_column(): void
    {
        $as = $this->account('country', $this->ids['countryA']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->rows('/country/host-targets', $as);
        $sql = array_map(fn (array $q) => strtolower($q['query']), DB::getQueryLog());
        DB::disableQueryLog();

        // the columns a query reads FROM the targets: what stands between `select` and `from user_target_earnings` (a subquery of the scope may
        // read other tables with `select *`: it reads no target column)
        $selected = [];
        foreach ($sql as $q) {
            if (preg_match('/^select (.*?) from `user_target_earnings`/s', $q, $m) === 1) {
                $selected[] = $m[1];
            }
        }
        $this->assertNotSame([], $selected, 'the control: the page read the targets');
        foreach ($selected as $columns) {
            $this->assertStringNotContainsString('*', str_replace('count(*)', '', $columns), 'a select of every column of the targets reads the money too: ' . $columns);
            $this->assertDoesNotMatchRegularExpression('/earning_usd|bd_commission_usd|app_profit|pending_earning_usd|cut_amount|`db`/', $columns, $columns);
        }
    }

    /**
     * Karam (11-12): a row of a user who is not a host (a plain user, in no agency now) is not listed. An agency's owner is a host in his own
     * agency (owner 11-14), so his row is listed, whatever his label.
     */
    public function test_a_row_of_a_user_who_is_not_a_host_is_not_listed(): void
    {
        $row = fn (int $user) => DB::table('user_target_earnings')->insert([
            'user_id' => $user, 'user_agency_id' => $this->ids['agencyA'], 'month' => (int) now()->month, 'year' => (int) now()->year,
            'hours' => 1, 'days' => 1, 'diamond' => 0, 'achieved_diamond' => 1111, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = (int) DB::table('users')->insertGetId([
            'name' => 'QA-PHT-OWNER-A', 'uid' => (string) random_int(10000000, 99999999), 'country_id' => $this->ids['countryA'],
            'agency_id' => $this->ids['agencyA'], 'is_host' => 1, 'type_user' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $plain = (int) DB::table('users')->insertGetId([
            'name' => 'QA-PHT-PLAIN-A', 'uid' => (string) random_int(10000000, 99999999), 'country_id' => $this->ids['countryA'],
            'agency_id' => 0, 'is_host' => 0, 'type_user' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row($owner);
        $row($plain);

        $text = implode(' | ', $this->rows('/country/host-targets', $this->account('country', $this->ids['countryA']))['body']);
        $this->assertStringNotContainsString('QA-PHT-PLAIN-A', $text, 'a user in no agency (a stale host label) is listed');
        $this->assertStringContainsString('QA-PHT-OWNER-A', $text, 'an agency\'s owner is a host in his own agency');
        $this->assertStringContainsString('QA-PHT-HOST-A', $text, 'the control: the host is listed');
    }
}
