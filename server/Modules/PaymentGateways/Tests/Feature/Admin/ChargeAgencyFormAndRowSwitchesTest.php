<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Contracts\ChargeAgencyGrants;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-11-08: the charge agency form asks for the agency name, the owner's UID and the country, and nothing else (no phone, no
 * on/off switch, no verified switch). The two switches are on the list rows, each with its own permission, and the stored owner is
 * users.id, never the UID.
 */
final class ChargeAgencyFormAndRowSwitchesTest extends TestCase
{
    use RequiresFeatures;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const STATUS = 'switch-status-charge-agency';

    private const TRUSTED = 'switch-trusted-charge-agency';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ]);
    }

    private function admin(array $slugs = []): Admin
    {
        $roleId = $slugs === [] ? $this->adminRoleId('administrator') : $this->adminRoleId('r-ca-' . uniqid());
        foreach ($slugs as $slug) {
            $permId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-caf-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA caf', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        return Admin::find($id);
    }

    /** the owner picker shows and checks the person's public number (users.uid) only on a server with the UID add-on; without it the number is the ID */
    private function requirePublicNumber(): void
    {
        if (! \App\Support\Identity\UserNumber::hasUid()) {
            $this->markTestSkipped('needs the public-number (UID) add-on: without it the owner is shown and checked by ID, not by users.uid');
        }
    }

    private function person(string $tag): User
    {
        return User::forceCreate([
            'name' => 'QA ' . $tag, 'uid' => (string) random_int(950000000, 959999999),
            'email' => 'qa-caf-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
        ]);
    }

    private function agency(User $owner, array $extra = []): ShippingAgency
    {
        return ShippingAgency::forceCreate(array_merge(['name' => 'QA agency ' . uniqid(), 'app_owner_id' => $owner->id, 'status' => 1, 'coins' => 0], $extra));
    }

    private function activeCountry(): int
    {
        $row = [];
        foreach (['name' => 'QA-C-' . uniqid(), 'e_name' => 'QA-C', 'coins' => 0, 'status' => 1, 'phone_code' => '000', 'language' => 'en', 'iso' => 'Q-' . uniqid(), 'iso3' => 'Q3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA'] as $col => $val) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return (int) DB::table('countries')->insertGetId($row);
    }

    private function dom(
string $html): \DOMXPath
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new \DOMXPath($doc);
    }

    /** @return list<string> the names of the inputs/selects of the page's main form, in order */
    private function formFieldNames(string $html): array
    {
        $x = $this->dom($html);
        $names = [];
        foreach ($x->query('//form[@pjax-container]//input|//form[@pjax-container]//select|//form[@pjax-container]//textarea') as $el) {
            $name = $el->getAttribute('name');
            if ($name !== '' && ! in_array($name, ['_token', '_method', '_previous_', 'after-save'], true) && $el->getAttribute('type') !== 'hidden') {
                $names[] = $name;
            }
        }

        return $names;
    }

    public function test_the_create_form_asks_name_then_owner_uid_then_country_and_nothing_else(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $html = (string) $this->get('/admin/charge-agency/create')->assertOk()->getContent();

        $names = $this->formFieldNames($html);
        $expected = \App\Support\FeatureModels::has('country') ? ['name', 'app_owner_id_uid', 'country_id'] : ['name', 'app_owner_id_uid'];
        $this->assertSame($expected, $names);
        foreach (['phone', 'status', 'charge_agency', 'owner_uid'] as $gone) {
            $this->assertStringNotContainsString('name="' . $gone . '"', $html, "{$gone} is not on the form");
        }
        $this->assertStringNotContainsString('Owner ID', $html);
        $this->assertStringContainsString('data-user-picker', $html, 'the owner is picked with the kit\'s user picker');
        $this->assertMatchesRegularExpression('#<input type="hidden" name="app_owner_id"#', $html, 'users.id travels in the picker\'s hidden field');
    }

    public function test_the_edit_form_follows_the_same_rules_and_shows_the_owner_uid(): void
    {
        $this->requirePublicNumber();
        $owner = $this->person('owner');
        $agency = $this->agency($owner);
        $this->actingAs($this->admin(), 'admin');

        $html = (string) $this->get('/admin/charge-agency/' . $agency->id . '/edit')->assertOk()->getContent();

        $expected = \App\Support\FeatureModels::has('country') ? ['name', 'app_owner_id_uid', 'country_id'] : ['name', 'app_owner_id_uid'];
        $this->assertSame($expected, $this->formFieldNames($html));
        $this->assertMatchesRegularExpression('#name="app_owner_id_uid"[^>]*value="' . $owner->uid . '"#', $html, 'the owner uid is filled in');
    }

    public function test_the_stored_owner_is_users_id_and_the_old_form_fields_are_not_taken_from_the_request(): void
    {
        $this->requirePublicNumber();
        $owner = $this->person('owner');
        $stranger = $this->person('stranger');
        $this->actingAs($this->admin(), 'admin');
        $country = \App\Support\FeatureModels::has('country') ? $this->activeCountry() : 0;

        $this->post('/admin/charge-agency', array_filter([
            'name' => 'QA by uid', 'app_owner_id' => $owner->id, 'app_owner_id_uid' => $owner->uid, 'country_id' => $country ?: null,
            'phone' => '0100', 'status' => 'off', 'charge_agency' => 'on',
        ]));

        $agency = ShippingAgency::where('name', 'QA by uid')->first();
        $this->assertNotNull($agency);
        $this->assertSame((int) $owner->id, (int) $agency->app_owner_id, 'users.id of the picked user, never the uid');
        $this->assertSame(1, (int) $agency->status, 'a new agency starts on whatever is posted');
        $this->assertEmpty($agency->phone, 'the phone is not taken from the form');
        $this->assertFalse(app(ChargeAgencyGrants::class)->isGranted((int) $agency->id), 'a new agency is not verified');
    }

    public function test_the_list_has_name_owner_country_two_switches_and_the_charge_action(): void
    {
        $this->requirePublicNumber();
        $owner = $this->person('owner');
        $agency = $this->agency($owner, ['name' => 'QA listed']);
        $agency->applyChargerSwitches(1, null);
        $this->actingAs($this->admin(), 'admin');
        app()->setLocale('ar');

        $html = (string) $this->get('/admin/charge-agency?locale=ar')->assertOk()->getContent();

        $this->assertStringContainsString('QA listed', $html);
        $this->assertStringContainsString($owner->uid, $html, 'the owner is shown with the uid');
        $this->assertStringContainsString('صاحب الوكالة', $html);
        $this->assertStringNotContainsString('Owner ID', $html);
        $x = $this->dom($html);
        $status = $x->query('//input[@data-ajax-toggle][substring(@data-url, string-length(@data-url) - string-length("/charge-agency/' . $agency->id . '/status") + 1) = "/charge-agency/' . $agency->id . '/status"]');
        $trusted = $x->query('//input[@data-ajax-toggle][substring(@data-url, string-length(@data-url) - string-length("/charge-agency/' . $agency->id . '/trusted") + 1) = "/charge-agency/' . $agency->id . '/trusted"]');
        $this->assertSame(1, $status->length);
        $this->assertSame(1, $trusted->length);
        $this->assertSame('label', $status->item(0)->parentNode->nodeName);
        $this->assertStringContainsString('pnl-switch', $status->item(0)->parentNode->getAttribute('class'));
        $this->assertTrue($status->item(0)->hasAttribute('checked'), 'on');
        $this->assertTrue($trusted->item(0)->hasAttribute('checked'), 'verified');
        $this->assertStringEndsWith('/charge-agency/' . $agency->id . '/status', $status->item(0)->getAttribute('data-url'));
    }

    public function test_the_row_switches_write_the_stored_state_each_under_its_own_permission(): void
    {
        $agency = $this->agency($this->person('owner'));

        $this->actingAs($this->admin([self::STATUS, 'browse-charge-agency']), 'admin');
        $this->postJson("/admin/charge-agency/{$agency->id}/status", ['enable' => 0])->assertOk()->assertJson(['value' => 0]);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agency->id)->value('status'));
        $this->postJson("/admin/charge-agency/{$agency->id}/status", ['enable' => 7])->assertStatus(422);
        $this->postJson("/admin/charge-agency/{$agency->id}/trusted", ['enable' => 1])->assertStatus(403);
        $this->assertFalse(app(ChargeAgencyGrants::class)->isGranted((int) $agency->id), 'the status permission does not mark verified');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin([self::TRUSTED]), 'admin');
        $this->postJson("/admin/charge-agency/{$agency->id}/trusted", ['enable' => 1])->assertOk()->assertJson(['value' => 1]);
        $this->assertTrue(app(ChargeAgencyGrants::class)->isGranted((int) $agency->id));
        $this->postJson("/admin/charge-agency/{$agency->id}/status", ['enable' => 1])->assertStatus(403);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agency->id)->value('status'), 'the verified permission does not switch it on');
    }

    public function test_edit_permission_alone_cannot_move_either_switch_and_the_list_draws_them_disabled(): void
    {
        $agency = $this->agency($this->person('owner'));
        $this->actingAs($this->admin(['browse-charge-agency', 'edit-charge-agency']), 'admin');

        $this->postJson("/admin/charge-agency/{$agency->id}/status", ['enable' => 0])->assertStatus(403);
        $this->postJson("/admin/charge-agency/{$agency->id}/trusted", ['enable' => 1])->assertStatus(403);
        $this->assertSame(1, (int) DB::table('agencies')->where('id', $agency->id)->value('status'));

        $html = (string) $this->get('/admin/charge-agency')->assertOk()->getContent();
        $box = $this->dom($html)->query('//input[@data-ajax-toggle][contains(@data-url, "/charge-agency/' . $agency->id . '/status")]');
        $this->assertSame(1, $box->length);
        $this->assertTrue($box->item(0)->hasAttribute('disabled'), 'the viewer sees the switch but cannot press it');
    }

    public function test_an_unknown_agency_is_a_404_not_a_write(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->postJson('/admin/charge-agency/2000000000/status', ['enable' => 0])->assertStatus(404);
    }

    public function test_the_user_balance_fields_follow_a_declared_permission_not_an_account_number(): void
    {
        $this->requireFeatures('AgencyApp'); // the balance fields are the agencies feature's slot on the users form
        $target = $this->person('target');
        $without = $this->admin(['browse-free-users', 'edit-free-users']);
        $this->actingAs($without, 'admin');
        $html = (string) $this->get('/admin/free-users/' . $target->id . '/edit')->getContent();
        $this->assertStringNotContainsString('name="user_diamond"', $html, 'no permission, no diamonds field');

        $this->app['auth']->forgetGuards();
        $with = $this->admin(['browse-free-users', 'edit-free-users', 'edit-user-balance-fields']);
        $this->actingAs($with, 'admin');
        $html = (string) $this->get('/admin/free-users/' . $target->id . '/edit')->getContent();
        $this->assertStringContainsString('name="name"', $html, 'the control: the form is drawn');
        // owner 11-13: the administrator adds coins only - no diamonds field whatever the permissions (AdminUserFormsWriteNoDiamondsTest)
        $this->assertStringNotContainsString('name="user_diamond"', $html, 'the permission gives a diamonds field');
    }

    public function test_saving_before_the_uid_lookup_finished_is_refused_with_a_reason_and_keeps_what_was_typed(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $country = \App\Support\FeatureModels::has('country') ? $this->activeCountry() : 0;

        // the picker's hidden users.id is still empty: the page was saved before the lookup answered
        $response = $this->from('/admin/charge-agency/create')->post('/admin/charge-agency', array_filter([
            'name' => 'QA early save', 'app_owner_id' => '', 'app_owner_id_uid' => '1234567', 'country_id' => $country ?: null,
        ]));

        $response->assertRedirect('/admin/charge-agency/create');
        $response->assertSessionHasErrors('app_owner_id');
        $this->assertSame(0, ShippingAgency::where('name', 'QA early save')->count(), 'nothing is saved');
        $this->assertSame('QA early save', session()->getOldInput('name'), 'the typed name stays in the form');
        $this->assertSame('1234567', session()->getOldInput('app_owner_id_uid'), 'the typed UID stays in the form');
    }

    public function test_the_owner_label_is_written_once_on_the_form(): void
    {
        $this->actingAs($this->admin(), 'admin');
        app()->setLocale('ar');

        $html = (string) $this->get('/admin/charge-agency/create?locale=ar')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '>' . __('paymentgateways::admin.charge_agency_owner') . '<') + substr_count($html, '>' . __('paymentgateways::admin.charge_agency_owner') . ' <'), 'the owner label appears once');
    }
}
