<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use Modules\PaymentGateways\Entities\ShippingAgency;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/**
 * The charger-agency screen had two copies, the platform's (AppearChargerAgencyController, 557 lines) and the one the country and
 * region portals run (AppearChargerAgencyPortalTrait, 674 lines); the platform's screen runs the trait now. These pin, on all three
 * screens, what the copies did differently and what the merge made one (each test names the copy that was wrong):
 *
 *  - the profile page loads its three lists on every request (the portals' loaded only the open tab, and the page switches tabs
 *    without a request: the other tab was empty until a reload), and the coin-log list pages with coins_page;
 *  - the coin-log list also reads the rows older writers stored with the class name as the owner type;
 *  - a freeze from a portal writes the #44 history row (only the platform's screen did);
 *  - the owner field of the platform's screen says so when the user is taken or does not exist (it was a 500 / a stored id);
 *  - the platform's show page reads the agency (it read a USER with the agency's id);
 *  - the platform's switch columns are not sortable on columns the table does not have.
 * And, so the merge is not a regression of what the platform's screen has of its own: its switches come with the edit permission,
 * its freeze-history and wallet columns, its status switch.
 * Since agencies 1.7.5 and 1.7.12 (owner 2026-11-05) the country and region screens only list and open a charge agency and print none of its
 * money: the lists, the paging and the freeze are judged on the platform screen, and the portals are judged to print and write nothing.
 */
class AppearChargerAgencyOneCopyTest extends TestCase
{
    use RequiresFeatures;
    use CharacterizesPortalScreens;
    use DatabaseTransactions;

    protected const FIXTURE = __DIR__ . '/../../../../../tests/Fixtures/portal-screens/none.json';
    protected const WRITE_ENV = 'APPEAR_CHARGER_ONE_COPY_NEVER_WRITES';

    private const AGENCY = 972901;
    private const OWNER = 971901;

    /** kind => profile url prefix */
    private const PROFILES = [
        'admin' => '/admin/shipping-agencies/profile/',
        'country_a' => '/country/shipping-agencies/profile/',
        'region' => '/region/profile-shipping-agency/',
    ];

    /** a page is long: say what is missing, not the page */
    private function has(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertTrue(str_contains($haystack, $needle), $message . ' - missing: ' . $needle);
    }

    private function hasNot(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertFalse(str_contains($haystack, $needle), $message . ' - found: ' . $needle);
    }

    protected function cacheSeed(): array
    {
        return ['host_agency' => 1];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('AdminPositions');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin agency screens need the MySQL schema.');
        }

        $this->cleanWorld(array_values(array_filter(
            ['users', 'profiles', 'charges', 'coin_logs', 'agency_freeze_histories', 'users_joined_agencies', 'gift_logs'],
            fn ($table) => Schema::hasTable($table)
        )));
        $slugs = ['browse-shipping-agency', 'show-shipping-agency', 'create-shipping-agency', 'edit-shipping-agency', 'switches-switch-shipping-agency'];
        $this->seedWorld(['country' => $slugs, 'region' => $slugs]);
        \App\Models\Admin::flushAllCachedPermissions();
    }

    private function user(int $id, int $country = self::COUNTRY_A): int
    {
        DB::table('users')->insert([
            'id' => $id, 'name' => 'QA-PS-USER-' . $id, 'uid' => 960000000 + $id, 'country_id' => $country, 'coin_balance' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function agency(int $id = self::AGENCY, ?int $owner = null, int $country = self::COUNTRY_A, bool $frozen = false): int
    {
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $id, 'name' => 'QA-PS-AGENCY-' . $id, 'type' => 2, 'country_id' => $country, 'app_owner_id' => $owner, 'coins' => 100, 'phone' => '1000' . $id,
            'phone_code' => '+20', 'status' => 1, 'is_frozen' => $frozen ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function profileText(string $kind, int $agency, string $query = '?tab=charges'): string
    {
        $response = $this->as($kind)->get(self::PROFILES[$kind] . $agency . $query);
        $this->assertSame(200, $response->getStatusCode(), "{$kind}: the profile page " . mb_substr(preg_replace("/\s+/", " ", strip_tags($response->getContent())), 0, 400));

        return $this->page($response)['text'];
    }

    /** the grid switch: an ajax PUT of one column */
    private function inline(string $url, array $data)
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put($url, $data);
    }

    private function seedMoney(int $agency): void
    {
        $user = (int) DB::table('agencies')->where('id', $agency)->value('app_owner_id');
        // sent by the agency, and received by it
        DB::table('charges')->insert([
            ['charger_id' => $agency, 'charger_type' => 'agency', 'user_id' => $user, 'user_type' => 'user', 'amount' => 4411, 'usd' => 4, 'created_at' => now(), 'updated_at' => now()],
            ['charger_id' => $user, 'charger_type' => 'user', 'user_id' => $agency, 'user_type' => 'agency', 'amount' => 5522, 'usd' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('coin_logs')->insert([
            ['user_id' => $agency, 'user_type' => 'shipping_agency', 'obtained_coins' => 6633, 'paid_usd' => 6, 'method' => 'stripe', 'status' => 1, 'trx' => 'QA-OCT-NEW', 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $agency, 'user_type' => ShippingAgency::class, 'obtained_coins' => 7744, 'paid_usd' => 7, 'method' => 'stripe', 'status' => 1, 'trx' => 'QA-OCT-LEGACY', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /** the money the profile of an agency prints, row by row: the platform admin's page only (agencies 1.7.12, owner 2026-11-05) */
    private const MONEY_MARKERS = ['4,411', '5,522', '6,633', '7,744', 'QA-OCT-NEW', 'QA-OCT-LEGACY'];

    public function test_the_platform_profile_loads_each_of_its_three_lists_on_its_own_tab(): void
    {
        // the profile page is the agencies feature's (AgencyApp: AppearChargerAgencyController); it is judged only where that feature is installed
        $this->requireFeatures('AgencyApp');

        $agency = $this->agency(self::AGENCY, $this->user(self::OWNER));
        $this->seedMoney($agency);

        // the tabs are links the server answers (the kit tab), so each list is judged on the tab that draws it
        $this->has('4,411', $this->profileText('admin', $agency, '?tab=charges'), 'admin: the sent list');
        $this->has('5,522', $this->profileText('admin', $agency, '?tab=resived'), 'admin: the received list');
        $this->has('QA-OCT-NEW', $this->profileText('admin', $agency, '?tab=coinsLog'), 'admin: the coin-log list');
    }

    public function test_a_country_and_a_region_profile_print_none_of_the_agencys_money(): void
    {
        $this->requireFeatures('AgencyApp');

        $agency = $this->agency(self::AGENCY, $this->user(self::OWNER));
        $this->seedMoney($agency);

        foreach (['country_a', 'region'] as $kind) {
            foreach (['charges', 'resived', 'coinsLog'] as $tab) {
                $text = $this->profileText($kind, $agency, '?tab=' . $tab);

                foreach (self::MONEY_MARKERS as $marker) {
                    $this->hasNot($marker, $text, "{$kind}: the {$tab} tab");
                }
            }
        }
    }

    public function test_the_platform_coin_log_list_reads_both_owner_types(): void
    {
        $agency = $this->agency(self::AGENCY, $this->user(self::OWNER));
        $this->seedMoney($agency);

        $text = $this->profileText('admin', $agency, '?tab=coinsLog');

        $this->has('QA-OCT-NEW', $text, 'admin');
        $this->has('QA-OCT-LEGACY', $text, 'admin: a row older writers stored with the class name');
    }

    public function test_the_platform_coin_log_list_pages_with_its_own_name(): void
    {
        $agency = $this->agency(self::AGENCY, $this->user(self::OWNER));
        for ($i = 1; $i <= 12; $i++) {
            DB::table('coin_logs')->insert(['user_id' => $agency, 'user_type' => 'shipping_agency', 'obtained_coins' => 100 + $i, 'status' => 1, 'trx' => 'QA-OCT-PAGE-' . $i, 'created_at' => now(), 'updated_at' => now()]);
        }

        $html = $this->as('admin')->get(self::PROFILES['admin'] . $agency . '?tab=coinsLog')->assertOk()->getContent();

        $this->has('coins_page=2', $html, 'admin: the next page of the coin logs');
    }

    public function test_a_freeze_writes_the_history_row_on_the_platform_screen_and_is_not_a_route_of_a_country_portal(): void
    {
        $agency = $this->agency(self::AGENCY + 1, $this->user(self::OWNER + 1));

        $this->as('admin')->inline('/admin/charge-agencies/' . $agency, ['is_frozen' => '1', '_edit_inline' => 'true'])->assertOk();

        $this->assertSame(1, (int) DB::table('agencies')->where('id', $agency)->value('is_frozen'), 'admin: frozen');
        $row = DB::table('agency_freeze_histories')->where('agency_id', $agency)->first();
        $this->assertNotNull($row, 'admin: one history row for the change');
        $this->assertTrue((bool) $row->frozen);
        $this->assertSame((int) $this->accounts['admin']->id, (int) $row->admin_id);

        // the same value again is not a change
        $this->as('admin')->inline('/admin/charge-agencies/' . $agency, ['is_frozen' => '1', '_edit_inline' => 'true'])->assertOk();
        $this->assertSame(1, DB::table('agency_freeze_histories')->where('agency_id', $agency)->count(), 'admin: a no-op writes nothing');

        // a charge agency is the platform admin's alone (agencies 1.7.5): the country portal has no write route for it, so no freeze and no history row
        $theirs = $this->agency(self::AGENCY + 2, $this->user(self::OWNER + 2));
        $this->as('country_a')->inline('/country/charge-agencies/' . $theirs, ['is_frozen' => '1', '_edit_inline' => 'true'])->assertStatus(405);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $theirs)->value('is_frozen'), 'country_a: not frozen');
        $this->assertSame(0, DB::table('agency_freeze_histories')->where('agency_id', $theirs)->count(), 'country_a: no history row');
    }

    public function test_the_platform_owner_field_says_so_when_the_user_owns_one_already_or_is_not_a_user(): void
    {
        $taken = $this->user(self::OWNER);
        $this->agency(self::AGENCY + 10, $taken);
        $other = $this->agency(self::AGENCY + 11);

        $ownedAlready = $this->as('admin')->from(url('/admin/charge-agencies'))->put('/admin/charge-agencies/' . $other, ['name' => 'QA-PS-AGENCY-RENAMED', 'app_owner_id' => $taken]);
        $this->has('QA-PS-AGENCY-' . (self::AGENCY + 10), (string) (($this->page($ownedAlready)['validation']['app_owner_id'] ?? [])[0] ?? ''), 'the message names the agency that owner already has');

        $missing = $this->as('admin')->from(url('/admin/charge-agencies'))->put('/admin/charge-agencies/' . $other, ['name' => 'QA-PS-AGENCY-RENAMED', 'app_owner_id' => 979901]);
        $this->assertSame('User not found', ($this->page($missing)['validation']['app_owner_id'] ?? [])[0] ?? null);

        $this->assertNull(DB::table('agencies')->where('id', $other)->value('app_owner_id'), 'and nothing was stored');
    }

    public function test_the_platform_show_page_reads_the_agency_not_a_user_with_its_id(): void
    {
        $agency = $this->agency();
        $this->assertFalse(DB::table('users')->where('id', $agency)->exists(), 'no user has the agency\'s id');

        $this->as('admin')->get('/admin/charge-agencies/' . $agency)->assertOk();
        $this->as('admin')->get('/admin/charge-agencies/' . ($agency + 500))->assertNotFound();
    }

    public function test_the_platform_grid_sorts_only_on_columns_the_table_has(): void
    {
        $this->agency();

        $html = $this->as('admin')->get('/admin/charge-agencies')->assertOk()->getContent();

        $this->has('_sort%5Bcolumn%5D=is_frozen', $html, 'the frozen column sorts');
        $this->hasNot('_sort%5Bcolumn%5D=charge_agency', $html);
        $this->hasNot('_sort%5Bcolumn%5D=appear_charger_agency', $html);
    }

    public function test_the_platform_grid_keeps_what_is_its_own(): void
    {
        $owner = $this->user(self::OWNER);
        $agency = $this->agency(self::AGENCY, $owner, self::COUNTRY_A, true);
        DB::table('agency_freeze_histories')->insert(['agency_id' => $agency, 'admin_id' => $this->accounts['admin']->id, 'frozen' => 1, 'created_at' => now()]);

        $html = $this->as('admin')->get('/admin/charge-agencies')->assertOk()->getContent();
        $text = $this->page($this->as('admin')->get('/admin/charge-agencies'))['text'];

        $this->has('/admin/shipping-agencies/profile/' . $agency, $html, 'the agency cell links to the platform profile');
        $this->has('QA-PS-AGENCY-' . $agency, $text);
        $this->has('QA-PS-USER-' . $owner, $text, 'the owner card');
        $this->has('Last Frozen Change', $text, 'the freeze-history column');
        $this->has('QA PS admin', $text, 'who froze it');
        $this->has('Charge', $text, 'the wallet top-up column of the owner account');
        $this->has('data-field="charge_agency"', $html, 'the switches');
        $this->has('data-field="appear_charger_agency"', $html);
    }

    public function test_the_platform_switches_come_with_the_edit_permission_not_a_switch_permission(): void
    {
        $this->agency();
        $role = $this->adminRoleId('qa-ps-edit-only', ['name' => 'QA PS edit only']);
        foreach (['browse-appear-charger-agency', 'edit-appear-charger-agency'] as $slug) {
            $this->permit($role, $slug);
        }
        $this->accounts['editor'] = $this->makeAccount(976051, 'employee', 'editor', null, null, $role);
        \App\Models\Admin::flushAllCachedPermissions();

        $html = $this->as('editor')->get('/admin/charge-agencies')->assertOk()->getContent();
        $this->has('data-field="charge_agency"', $html, 'no separate switches permission on the platform screen');

        $this->as('editor')->inline('/admin/charge-agencies/' . self::AGENCY, ['is_frozen' => '1', '_edit_inline' => 'true'])->assertOk();
        $this->assertSame(1, (int) DB::table('agencies')->where('id', self::AGENCY)->value('is_frozen'));
    }
}
