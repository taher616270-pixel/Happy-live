<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Support\VersionPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Support\ChargingAgents;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * A server with wallet, payment gateways and their add-ons but without the agencies feature has no agencies table, no diamond balance on
 * users and no diamond exchange route. The feature runs there whole: what only makes sense with charging agents (their pages, their API,
 * the shipping agencies flag of the app) is a clean 404 / false, what works without them (the packages, user charges, the charge settings,
 * the region report, the shipping agency report) answers 200 and never asks the missing table or column.
 *
 * Every test here asks the queries that really ran (DB::listen), so a query on `agencies` or `diamond_balance` fails it on a server that has
 * the table too; the pages' answer is read from the response, soft errors included (the panel draws a failing grid as a 200 page).
 */
final class ChargingAgentsAbsentTest extends TestCase
{
    use DatabaseTransactions;
    use FillsRows;
    use ProvisionsAdminRbac;

    /** @var list<string> */
    private array $sql = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::put('host_agency', 1);
        ChargingAgents::force(false);
        $this->sql = [];
        DB::listen(function ($query): void {
            $this->sql[] = $query->sql;
        });
    }

    protected function tearDown(): void
    {
        ChargingAgents::force(null);
        parent::tearDown();
    }

    private function admin(): void
    {
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-agents-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA agents', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function appUser(): User
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        $user = User::forceCreate(['name' => 'QA agents user', 'uid' => (string) random_int(930000000, 939999999), 'email' => 'qa-agents-' . uniqid() . '@example.test', 'password' => bcrypt('x')]);
        Sanctum::actingAs($user);

        return $user;
    }

    /** @param list<string> $needles */
    private function queriesMentioning(array $needles): array
    {
        return array_values(array_filter($this->sql, function (string $sql) use ($needles): bool {
            foreach ($needles as $needle) {
                if (str_contains($sql, $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** a page that works without agents must not ask the table; on a server that has it other features read it too, so there only the answer is held */
    private function assertNoQueryOnAgencies(bool $onlyWhereTheTableIsAbsent = false): void
    {
        if ($onlyWhereTheTableIsAbsent && Schema::hasTable('agencies')) {
            return;
        }

        $this->assertSame([], $this->queriesMentioning(['`agencies`', ' agencies ']), 'a page or call of a server with no charging agents asked the agencies table');
    }

    /** the text of a page with its scripts and styles taken out */
    private function pageText(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $html))));
    }

    private function assertPageHasNoError(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('/QueryException|SQLSTATE|Unknown column|is not defined|Call to undefined|Target class/', $this->pageText($html));
    }

    public function test_the_agents_pages_are_a_404_and_never_ask_the_agencies_table(): void
    {
        $this->admin();

        foreach (['agency-country', 'agency-country/create', 'charge-country', 'charge-country/create', 'agent-earning-withdrawal-requests', 'agent-requests-history', 'charges'] as $path) {
            $this->get('/admin/' . $path)->assertNotFound();
        }
        $this->assertNoQueryOnAgencies();
    }

    public function test_the_agents_api_is_a_json_404_and_never_asks_the_agencies_table(): void
    {
        $this->appUser();

        $this->getJson('/api/agencies/get-info')->assertNotFound()->assertJson(['success' => false]);
        $this->getJson('/api/agencies/get-info/1')->assertNotFound();
        $this->getJson('/api/agencies/charge-agent-history?type=sent')->assertNotFound();
        $this->postJson('/api/agencies/search-agent', ['country_id' => 1])->assertNotFound();
        $this->postJson('/api/agencies/update-info', [])->assertNotFound();
        $this->postJson('/api/search-user-agency', ['type' => 'agency', 'id' => 1])->assertNotFound();
        $this->assertNoQueryOnAgencies();
    }

    public function test_the_agency_picker_is_an_empty_page(): void
    {
        $this->appUser();

        $this->getJson('/api/search/charges?type=agency&q=a')->assertOk()->assertJsonPath('data', []);
        $this->assertNoQueryOnAgencies();
    }

    public function test_the_app_flag_of_the_shipping_agencies_follows_the_agents(): void
    {
        $this->assertFalse((bool) VersionPayload::value('is_show_shipping_agencies', true));

        ChargingAgents::force(true);
        $this->assertTrue((bool) VersionPayload::value('is_show_shipping_agencies', false));
    }

    public function test_the_user_charges_page_does_not_ask_for_the_diamond_balance(): void
    {
        $this->admin();
        // the grid counts first and reads its rows only when there are some
        User::forceCreate(['name' => 'QA charged', 'uid' => (string) random_int(940000000, 949999999), 'email' => 'qa-charged-' . uniqid() . '@example.test', 'password' => bcrypt('x')]);

        $html = $this->get('/admin/user-charges')->assertOk()->getContent();

        $this->assertSame([], $this->queriesMentioning(['diamond_balance']), 'the grid selects a column of the agencies feature');
        $this->assertPageHasNoError($html);
    }

    public function test_the_charge_settings_page_draws_the_exchange_tab_only_where_its_route_is(): void
    {
        $this->admin();

        $html = $this->get('/admin/charges-settings')->assertOk()->getContent();

        $this->assertPageHasNoError($html);
        $this->assertSame(Route::has('admin.exchange-coins'), str_contains($html, 'id="coinExchange"'), 'the exchange pane follows the route it saves through');
    }

    public function test_the_region_charge_report_has_no_agency_filter_and_does_not_ask_the_agencies_table(): void
    {
        $this->admin();

        $html = $this->get('/admin/region-charges-reports')->assertOk()->getContent();

        $this->assertPageHasNoError($html);
        $this->assertNoQueryOnAgencies(true);
    }

    public function test_the_coin_log_report_names_no_agent_and_does_not_ask_the_agencies_table(): void
    {
        $this->admin();
        // a purchase log of the shipping kind, as an older server may still hold one
        $this->fillRow('coin_logs', ['user_type' => 'shipping_agency', 'user_id' => 987654, 'status' => 1]);

        $html = $this->get('/admin/coin-logs-reports')->assertOk()->getContent();

        $this->assertPageHasNoError($html);
        $this->assertNoQueryOnAgencies(true);
    }

    public function test_a_user_has_no_shipping_agency_instead_of_a_query_on_the_missing_table(): void
    {
        if (Schema::hasTable('agencies')) {
            $this->markTestSkipped('This server has the agencies table: the relation is the real one.');
        }

        $this->assertSame(0, User::query()->whereHas('shippingAgency')->count());
        $this->assertGreaterThanOrEqual(0, User::query()->whereDoesntHave('shippingAgency')->count());
    }
}
