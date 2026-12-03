<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/** adam: the unified charger-agency screen (platform / country / region) under a hostile country manager. */
class ChargerScreenHostileManagerTest extends TestCase
{
    use RequiresFeatures;
    use CharacterizesPortalScreens;
    use DatabaseTransactions;

    protected const FIXTURE = __DIR__ . '/../../Fixtures/portal-screens/none.json';
    protected const WRITE_ENV = 'CHARGER_SCREEN_HOSTILE_NEVER_WRITES';

    protected function cacheSeed(): array
    {
        return ['host_agency' => 1];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('AdminPositions');
        $this->cleanWorld(array_values(array_filter(
            ['users', 'profiles', 'charges', 'coin_logs', 'agency_freeze_histories', 'users_joined_agencies', 'gift_logs'],
            fn ($t) => Schema::hasTable($t)
        )));
        $slugs = ['browse-shipping-agency', 'show-shipping-agency', 'create-shipping-agency', 'edit-shipping-agency', 'switches-switch-shipping-agency'];
        $this->seedWorld(['country' => $slugs, 'region' => $slugs]);
        \App\Models\Admin::flushAllCachedPermissions();
    }

    private function user(int $id, int $country): int
    {
        DB::table('users')->insert(['id' => $id, 'name' => 'QA-HM-U-' . $id, 'uid' => 950000000 + $id, 'country_id' => $country, 'coin_balance' => 1000, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function agency(int $id, ?int $owner, int $country, int $coins = 100): int
    {
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert(['id' => $id, 'name' => 'QA-HM-A-' . $id, 'type' => 2, 'country_id' => $country, 'app_owner_id' => $owner, 'coins' => $coins, 'phone' => '2000' . $id,
            'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function putAs(string $kind, string $url, array $data)
    {
        return $this->as($kind)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put($url, $data);
    }

    private function row(int $id): object
    {
        return DB::table('agencies')->where('id', $id)->first();
    }

    public function test_a_country_manager_cannot_freeze_or_edit_another_countrys_charger_agency(): void
    {
        $mine = $this->agency(951001, $this->user(951101, self::COUNTRY_A), self::COUNTRY_A);
        $theirs = $this->agency(951002, $this->user(951102, self::COUNTRY_B), self::COUNTRY_B);

        // a charge agency is the platform admin's alone (agencies 1.7.5, owner 2026-11-05): the country portal has no write route for it, own agency or foreign
        $r = $this->putAs('country_a', '/country/charge-agencies/' . $theirs, ['is_frozen' => '1', '_edit_inline' => 'true']);
        $this->assertContains($r->getStatusCode(), [403, 404, 405], 'freeze of a foreign agency');
        $this->assertSame(0, (int) $this->row($theirs)->is_frozen);
        $this->assertSame(0, DB::table('agency_freeze_histories')->where('agency_id', $theirs)->count());

        $r = $this->putAs('country_a', '/country/charge-agencies/' . $theirs, ['name' => 'pwned', 'app_owner_id' => 951101, 'phone' => '1', 'status' => 1]);
        $this->assertContains($r->getStatusCode(), [403, 404, 405], 'edit of a foreign agency');
        $this->assertNotSame('pwned', $this->row($theirs)->name);

        $r = $this->putAs('country_a', '/country/charge-agencies/' . $mine, ['is_frozen' => '1', '_edit_inline' => 'true']);
        $this->assertContains($r->getStatusCode(), [403, 404, 405], 'freeze of its own agency');
        $this->assertSame(0, (int) $this->row($mine)->is_frozen);
        $this->assertSame(0, DB::table('agency_freeze_histories')->where('agency_id', $mine)->count());
    }

    public function test_the_owner_can_only_be_moved_to_a_user_of_the_managers_country_and_never_to_a_taken_one(): void
    {
        $uA = $this->user(951201, self::COUNTRY_A);
        $uB = $this->user(951202, self::COUNTRY_B);
        $uA2 = $this->user(951203, self::COUNTRY_A);
        $mine = $this->agency(951003, $uA, self::COUNTRY_A);
        $other = $this->agency(951004, $uA2, self::COUNTRY_A);

        // the owner is the platform admin's to move (agencies 1.7.5): a country manager moves it to nobody, a free user of his own country included
        $free = $this->user(951204, self::COUNTRY_A);
        foreach ([$uB, $uA2, $free] as $target) {
            $this->putAs('country_a', '/country/charge-agencies/' . $mine, ['name' => 'x', 'app_owner_id' => $target, 'phone' => '5', 'status' => 1]);
            $this->assertSame($uA, (int) $this->row($mine)->app_owner_id, "owner must not move to $target");
        }
        $this->assertSame(self::COUNTRY_A, (int) $this->row($mine)->country_id);
    }

    public function test_extra_columns_in_the_put_are_not_mass_assigned_and_type_and_country_stay(): void
    {
        $u = $this->user(951301, self::COUNTRY_A);
        $mine = $this->agency(951005, $u, self::COUNTRY_A, 100);
        $this->putAs('country_a', '/country/charge-agencies/' . $mine, [
            'name' => 'renamed', 'app_owner_id' => $u, 'phone' => '7', 'status' => 1,
            'coins' => 99999999, 'type' => 1, 'country_id' => self::COUNTRY_B, 'is_frozen' => 1, 'agency_manger_id' => 1, 'transfer_balance' => 5,
        ]);
        $row = $this->row($mine);
        $this->assertSame(100, (int) $row->coins, 'coins mass-assigned');
        $this->assertSame(2, (int) $row->type);
        $this->assertSame(self::COUNTRY_A, (int) $row->country_id);
        $this->assertSame(0, (int) $row->is_frozen, 'a freeze smuggled into the full form');
    }

    public function test_region_cannot_write_and_country_cannot_forge_a_country_on_create(): void
    {
        $u = $this->user(951401, self::COUNTRY_A);
        $mine = $this->agency(951006, $u, self::COUNTRY_A);
        $r = $this->putAs('region', '/region/charge-agencies/' . $mine, ['is_frozen' => '1', '_edit_inline' => 'true']);
        $this->assertContains($r->getStatusCode(), [403, 404, 405]);
        $this->assertSame(0, (int) $this->row($mine)->is_frozen);

        $u2 = $this->user(951402, self::COUNTRY_B);
        $before = DB::table('agencies')->count();
        $this->as('country_a')->post('/country/charge-agencies', ['name' => 'forged', 'app_owner_id' => $u2, 'phone' => '3', 'country_id' => self::COUNTRY_B, 'status' => 1]);
        $this->assertSame($before, DB::table('agencies')->count(), 'an agency was created for a foreign owner');
    }

    public function test_a_freeze_shaped_request_with_other_columns_is_not_a_freeze_request(): void
    {
        $u = $this->user(951501, self::COUNTRY_A);
        $mine = $this->agency(951007, $u, self::COUNTRY_A);
        $this->putAs('country_a', '/country/charge-agencies/' . $mine, ['is_frozen' => '1', '_edit_inline' => 'true', 'name' => 'smuggled', 'app_owner_id' => $u, 'phone' => '9', 'country_id' => self::COUNTRY_B]);
        $row = $this->row($mine);
        $this->assertSame(self::COUNTRY_A, (int) $row->country_id, 'the agency was re-homed to a foreign country through the freeze shortcut');
        $this->assertSame(0, (int) $row->is_frozen, 'the freeze shortcut took more than one column');
    }

    public function test_only_the_admin_creates_a_charger_agency_a_country_or_region_account_is_refused(): void
    {
        $u = $this->user(951502, self::COUNTRY_A);
        $before = DB::table('agencies')->count();

        foreach (['country_a' => '/country/charge-agencies', 'region' => '/region/charge-agencies'] as $kind => $url) {
            $r = $this->as($kind)->post($url, ['name' => 'QA-HM-NEW', 'app_owner_id' => $u, 'phone' => '4', 'status' => 1]);
            $this->assertContains($r->getStatusCode(), [403, 404, 405], "{$kind} must be refused");
        }
        $this->assertSame($before, DB::table('agencies')->count(), 'a portal account created a charger agency');
        $this->assertNull(DB::table('agencies')->where('name', 'QA-HM-NEW')->first());

        // the create form is not a route of the country portal (agencies 1.7.5): it is not served, whether as a 403 or as a missing page
        $this->assertContains($this->as('country_a')->get('/country/charge-agencies/create')->getStatusCode(), [403, 404]);
    }

    public function test_only_the_admin_grants_the_mark_a_country_or_region_account_is_refused(): void
    {
        $u = $this->user(951503, self::COUNTRY_A);
        $mine = $this->agency(951008, $u, self::COUNTRY_A);
        $grants = app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class);

        foreach (['country_a' => '/country/charge-agencies/', 'region' => '/region/charge-agencies/'] as $kind => $url) {
            $r = $this->putAs($kind, $url . $mine, ['charge_agency' => '1', '_edit_inline' => 'true']);
            $this->assertContains($r->getStatusCode(), [403, 404, 405], "{$kind} must be refused");
            $this->assertFalse($grants->isGranted($mine), "{$kind} granted the mark");
        }

        $r = $this->putAs('admin', '/admin/charge-agencies/' . $mine, ['charge_agency' => '1', '_edit_inline' => 'true']);
        $this->assertSame(200, $r->getStatusCode());
        $this->assertTrue($grants->isGranted($mine), 'control: the admin grants the mark');
    }

    public function test_the_admin_creates_a_charger_agency(): void
    {
        $u = $this->user(951504, self::COUNTRY_A);
        $this->as('admin')->post('/admin/charge-agencies', ['name' => 'QA-HM-NEW-ADMIN', 'app_owner_id' => $u, 'phone' => '4', 'status' => 1, 'country_id' => self::COUNTRY_A]);
        $row = DB::table('agencies')->where('name', 'QA-HM-NEW-ADMIN')->first();
        $this->assertNotNull($row, 'control: the admin create did not happen');
        $this->assertSame(2, (int) $row->type, 'a charger agency must be type 2');
    }

    public function test_the_deleted_transfer_route_of_the_portals_is_really_gone(): void
    {
        foreach (['country_a' => '/country/charge-agencies/transferSalary', 'region' => '/region/charge-agencies/transferSalary'] as $kind => $url) {
            $r = $this->as($kind)->post($url, ['transfer_salary_reliable_shipping_agency' => 'true']);
            $this->assertContains($r->getStatusCode(), [403, 404, 405], $kind);
            $this->assertNotSame('1', (string) DB::table('settings')->where('key', 'transfer_salary_reliable_shipping_agency')->value('value'));
        }
    }
}
