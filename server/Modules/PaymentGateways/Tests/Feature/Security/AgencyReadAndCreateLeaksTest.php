<?php

namespace Modules\PaymentGateways\Tests\Feature\Security;

use Tests\Feature\Security\ShippingAgencyHookRootFixTest;

use App\Models\Admin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Form\Entities\FormRequest;
use Modules\PaymentGateways\Entities\ChargeAgency;
use Tests\TestCase;

/**
 * The two items d6a80b4c found on the way past and left alone, because they sit
 * outside POST /api/agencies/update-info:
 *
 *   A. GET /api/agencies/get-info/{agency} is route-model-bound with no
 *      ownership check at all. Any signed-in account names any shipping-agency
 *      id and receives AgencyResource for it.
 *
 *   B. Modules/Form/.../FormRequestController::approveShapingAgency() calls
 *      ShippingAgency::create(), and ShippingAgency::boot():323,333 reads
 *      request() rather than the model - so the HTTP request that approves a
 *      form decides whether the new agency is born with the PAID charging
 *      right and whether its owner is advertised as a charger.
 *
 * A is measured against the app before it is called a leak. The endpoint is
 * NOT owner-only by design: four call sites in the Flutter app pass a
 * non-null id, and every one of them is a visitor looking at somebody else's
 * agency -
 *
 *   card_shipping_agent.dart:23                the charge/withdraw browse list
 *   theme2_visitor_relation_tab.dart:78        another user profile tab
 *   transaction_details_bottom_sheet.dart:169  a transaction counterparty
 *   web_view_events.dart:455                   an in-app deep link
 *
 * - and all four open ShowShippingAgency(agencyData: null, isProfile: true),
 * which renders exactly four things: img, name, id and owner{name, uid,
 * image}. Closing the route would break a shipping-agency browse screen that
 * works today; narrowing the payload for non-owners would not. Both halves are
 * pinned below.
 *
 * What is still a leak, and how much: POST /api/agencies/search-agent already
 * publishes owner identity, countries and payment gateways for every shipping
 * agency WHOSE OWNER OPTED IN (appear_charger_agency = 1,
 * ChargeAgentLookupsController, rendered by ChargeAgentResource). The
 * delta get_info adds is the agency that did NOT opt in, plus agencies.phone -
 * the WhatsApp number captured at approval - which ChargeAgentResource never
 * emits (it emits users.phone of the owner). So: the contact number of every
 * shipping agency on the platform, opted in or not, enumerable by id.
 */
class AgencyReadAndCreateLeaksTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the real MySQL schema.');
        }

        foreach (['agencies', 'users', 'charge_agencies', 'form_requests', 'admin_users',
                  'countries', 'payment_gateways', 'user_payment_gateways', 'agency_countries'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Storage::fake(\App\Helpers\Common::webDisk());
        Cache::flush();
    }

    // ---------------------------------------------------------------
    // fixtures
    // ---------------------------------------------------------------

    private function user(string $tag, array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name'                  => 'adam-leak-' . $tag,
            'uid'                  => (string) random_int(1000000, 9999999),
            'appear_charger_agency' => 0,
            'created_at'            => now(),
            'updated_at'            => now(),
        ], $extra));

        return User::find($id);
    }

    private function shippingAgency(?int $ownerId, array $extra = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'name'         => 'adam-leak-ag-' . uniqid(),
            'type'         => 2,
            'status'       => 1,
            'is_frozen'    => 0,
            'app_owner_id' => $ownerId,
            'phone'        => '0100' . random_int(1000000, 9999999),
            'img'          => 'agencies/adam-leak.png',
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $extra));
    }

    private function countryId(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => 'adam-leak-country-' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function gatewayId(): int
    {
        return (int) DB::table('payment_gateways')->insertGetId([
            'title'      => 'adam-leak-gw-' . uniqid(),
            'photo'      => 'x.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A real device token: the API group runs checkLatestToken. */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('adam-leak')->plainTextToken];
    }

    private function getInfo(User $caller, ?int $agencyId): array
    {
        $url = $agencyId === null
            ? '/api/agencies/get-info'
            : '/api/agencies/get-info/' . $agencyId;

        $response = $this->withHeaders($this->bearer($caller))->getJson($url);
        $response->assertOk();

        return $response->json('data') ?? [];
    }

    // ===============================================================
    // A. GET /api/agencies/get-info/{id}
    // ===============================================================

    /**
     * The leak the commit named. A stranger - no ownership, no membership, no
     * panel account - reads the agency contact number straight off the id.
     *
     * The victim here has appear_charger_agency = 0, i.e. the owner has NOT
     * opted into the charger listing, so search-agent does not return this
     * agency at all. There is no other endpoint that hands this number out.
     */
    public function test_a_stranger_reads_the_contact_phone_of_any_shipping_agency_by_id(): void
    {
        $owner = $this->user('victim-owner-phone');
        $agencyId = $this->shippingAgency($owner->id, ['phone' => '01099887766']);

        $data = $this->getInfo($this->user('stranger-phone'), $agencyId);

        $this->assertNotSame(
            '01099887766',
            $data['phone'] ?? null,
            'get-info/{id} handed a stranger the agency contact number. The app never renders '
            . 'phone on the visitor screen (ShowShippingAgency), so narrowing the payload for '
            . 'non-owners costs the app nothing.'
        );
    }

    /**
     * The same read, on the two pivots. These ARE public for an opted-in agency
     * through search-agent, so the fixture below is deliberately NOT opted in:
     * this asserts the delta, not the overlap.
     */
    public function test_a_stranger_reads_no_contact_data_of_an_unlisted_agency(): void
    {
        $owner = $this->user('victim-owner-pivots', ['appear_charger_agency' => 0]);
        $agencyId = $this->shippingAgency($owner->id, ['phone' => '01066667777', 'notice' => 'adam-leak-notice-2']);

        $data = $this->getInfo($this->user('stranger-pivots'), $agencyId);

        // the old gateway and country lists no longer exist on the card; the agent's payment methods are meant for buyers (owner 2026-11-16)
        $this->assertArrayNotHasKey('payments', $data);
        $this->assertArrayNotHasKey('countries', $data);
        foreach (['phone', 'notice', 'url', 'coins', 'dollar'] as $private) {
            $this->assertArrayNotHasKey($private, $data, "the owner field {$private} reached a stranger");
        }
        $this->assertStringNotContainsString('01066667777', json_encode($data), 'the agency phone leaked to a stranger');
    }

    /**
     * notice / url are the agency back-office copy. Nothing in the visitor
     * screen reads them.
     */
    public function test_a_stranger_does_not_read_the_agency_internal_notice(): void
    {
        $owner = $this->user('victim-owner-notice');
        $agencyId = $this->shippingAgency($owner->id, [
            'notice' => 'adam-leak-internal-notice',
            'url'    => 'https://adam-leak.example/private',
        ]);

        $data = $this->getInfo($this->user('stranger-notice'), $agencyId);

        $this->assertSame('', $data['notice'] ?? '', 'the internal notice leaked to a stranger');
        $this->assertSame('', $data['url'] ?? '', 'the internal url leaked to a stranger');
    }

    // ---------------------------------------------------------------
    // A - THE REVERSE RISK. Closing this route, or trimming it past
    // what the app draws, is an outage. Four pins.
    // ---------------------------------------------------------------

    /**
     * ShowShippingAgency renders img, name, id and owner{name, uid, image}
     * and nothing else. A visitor must keep receiving all four, at 200.
     */
    public function test_a_stranger_still_receives_the_fields_the_visitor_screen_draws(): void
    {
        $owner = $this->user('visible-owner');
        $agencyId = $this->shippingAgency($owner->id, ['name' => 'adam-leak-public-name']);

        $data = $this->getInfo($this->user('visitor'), $agencyId);

        $this->assertSame($agencyId, $data['id'] ?? null, 'the visitor screen lost the agency id');
        $this->assertSame('adam-leak-public-name', $data['name'] ?? null, 'the visitor screen lost the name');
        $this->assertSame('agencies/adam-leak.png', $data['img'] ?? null, 'the visitor screen lost the image');
        $this->assertSame($owner->id, $data['owner']['id'] ?? null, 'the visitor screen lost the owner');
        $this->assertSame($owner->name, $data['owner']['name'] ?? null, 'the visitor screen lost the owner name');
    }

    /**
     * The owner edit screen. charge_agency_screen.dart sends NO id (get-info
     * with no parameter) and the controller resolves the agency by
     * whereAppOwnerId. Every field that screen writes back through update-info
     * must still arrive.
     */
    public function test_the_owner_reading_without_an_id_still_receives_everything(): void
    {
        $owner = $this->user('self-owner-noid');
        $agencyId = $this->shippingAgency($owner->id, ['phone' => '01055554444', 'notice' => 'mine']);

        $data = $this->getInfo($owner, null);

        $this->assertSame($agencyId, $data['id'] ?? null);
        $this->assertSame('01055554444', $data['phone'] ?? null, 'the owner lost their own phone');
        $this->assertSame('mine', $data['notice'] ?? null, 'the owner lost their own notice');
        // the agent's own payment methods replaced the gateway pivot and the shipping countries (owner 2026-11-16): the card carries that list
        $this->assertArrayHasKey('payment_methods', $data, 'the owner lost the list of his own payment methods');
        $this->assertArrayNotHasKey('payments', $data);
        $this->assertArrayNotHasKey('countries', $data);
        $this->assertArrayHasKey('dollar', $data, 'the owner lost the wallet block');
        $this->assertArrayHasKey('coins', $data, 'the owner lost the wallet block');
    }

    /** The same owner, arriving WITH their own id - the route still binds. */
    public function test_the_owner_reading_their_own_agency_by_id_still_receives_everything(): void
    {
        $owner = $this->user('self-owner-byid');
        $agencyId = $this->shippingAgency($owner->id, ['phone' => '01077778888']);

        $data = $this->getInfo($owner, $agencyId);

        $this->assertSame('01077778888', $data['phone'] ?? null, 'the owner lost their phone by id');
        $this->assertArrayHasKey('dollar', $data, 'the owner lost the wallet block by id');
    }

    /** Already true before this file; pinned so a rewrite cannot undo it. */
    public function test_the_wallet_block_stays_hidden_from_a_stranger(): void
    {
        $agencyId = $this->shippingAgency($this->user('wallet-owner')->id, ['coins' => 5000]);

        $data = $this->getInfo($this->user('wallet-stranger'), $agencyId);

        $this->assertArrayNotHasKey('coins', $data, 'the wallet block opened for a stranger');
        $this->assertArrayNotHasKey('dollar', $data, 'the wallet block opened for a stranger');
    }

    // ===============================================================
    // B. Form approval -> ShippingAgency::create() -> the saving hook
    // ===============================================================

    private function panelActor(string $type = 'bd'): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'adam_leak_' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'adam leak actor',
            'type'       => $type === 'bd' ? 'employee' : $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // the /bd portal is gone: whoever approves works in the one panel and needs its approve permission, so the actor holds the administrator role
        $role = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function shippingTemplateId(): int
    {
        return (int) DB::table('form_templates')->insertGetId([
            'title'      => '{"en":"adam-leak-template"}',
            'form_type'  => 'shipping_agency',
            'is_active'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function pendingShippingForm(User $applicant, ?int $bdId): FormRequest
    {
        $id = DB::table('form_requests')->insertGetId([
            'form_template_id'   => $this->shippingTemplateId(),
            'submitted_by'       => $applicant->id,
            'bd_id'              => $bdId,
            'name'               => 'adam-leak-form-agency',
            'whatsapp_number'    => '01011112222',
            'form_template_type' => 'shipping_agency',
            'data'               => '[]',
            'status'             => 'pending',
            'created_at'         => now(),
            'updated_at'         => now(),
        ]);

        return FormRequest::findOrFail($id);
    }

    private function approve(Admin $actor, FormRequest $form, array $body = [], array $query = [])
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($actor, 'admin');

        // A BD actor lives on the /bd portal: EnsureAdminPortalType bounces
        // type = bd off /admin to /bd/login. app/Bd/routes.php:128 registers
        // the SAME FormRequestController::approve there.
        // the /bd portal is gone (the BD works in the one panel): every actor posts to /admin
        $prefix = '/admin';
        $url = $prefix . '/requests/' . $form->id . '/approve';

        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $this->postJson($url, $body);
    }

    private function newAgencyOf(User $owner): ?object
    {
        return DB::table('agencies')->where('app_owner_id', $owner->id)->where('type', 2)->first();
    }

    /**
     * The exploit. A BD - not a platform admin; resolveScopedRequest():398 lets
     * type = bd through WITHOUT Permission::check() as long as the form carries
     * their bd_id - approves a shipping-agency application and adds one key to
     * the body. ShippingAgency::boot() reads it off request() and writes
     * charge_agencies, which is the PAID charging right.
     */
    public function test_approving_a_shipping_form_with_charge_agency_in_the_body_mints_paid_rights(): void
    {
        $bd = $this->panelActor('bd');
        $applicant = $this->user('form-applicant-body');
        $form = $this->pendingShippingForm($applicant, $bd->id);

        $this->approve($bd, $form, ['charge_agency' => 1]);

        $agency = $this->newAgencyOf($applicant);
        $this->assertNotNull($agency, 'the legitimate approval did not create the agency at all');

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agency->id)->count(),
            'the approval body granted the new agency the paid charging right. Nothing in '
            . 'approveShapingAgency() writes it - ShippingAgency::boot() read it out of request().'
        );
    }

    /**
     * The same key in the query string. request()->has() answers from all(), so
     * a body-only defence would miss this one - the same encoding trick
     * d6a80b4c measured on update-info.
     */
    public function test_approving_a_shipping_form_with_charge_agency_in_the_query_mints_paid_rights(): void
    {
        $bd = $this->panelActor('bd');
        $applicant = $this->user('form-applicant-query');
        $form = $this->pendingShippingForm($applicant, $bd->id);

        $this->approve($bd, $form, [], ['charge_agency' => 1]);

        $agency = $this->newAgencyOf($applicant);
        $this->assertNotNull($agency, 'the legitimate approval did not create the agency at all');

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agency->id)->count(),
            'a query-string key granted the paid charging right'
        );
    }

    /**
     * The other hook on the same save. appear_charger_agency is the column that
     * lists a person to every user in the app as a charger
     * (ChargeAgentLookupsController).
     */
    public function test_approving_a_shipping_form_cannot_advertise_the_new_owner_as_a_charger(): void
    {
        $bd = $this->panelActor('bd');
        $applicant = $this->user('form-applicant-appear');
        $form = $this->pendingShippingForm($applicant, $bd->id);

        $this->approve($bd, $form, ['appear_charger_agency' => 1]);

        $this->assertSame(
            0,
            (int) DB::table('users')->where('id', $applicant->id)->value('appear_charger_agency'),
            'the approval request advertised the new owner as a charger'
        );
    }

    // ---------------------------------------------------------------
    // B - THE REVERSE RISK. A clean approval must still do its whole job.
    // ---------------------------------------------------------------

    public function test_a_clean_approval_still_creates_the_agency_and_grants_the_role(): void
    {
        $bd = $this->panelActor('bd');
        $applicant = $this->user('form-applicant-clean', ['type_user' => 1]);
        $form = $this->pendingShippingForm($applicant, $bd->id);

        $response = $this->approve($bd, $form);
        $this->assertSame(200, $response->getStatusCode(), 'the ordinary approval stopped working');

        $agency = $this->newAgencyOf($applicant);
        $this->assertNotNull($agency, 'the ordinary approval no longer creates the agency');
        $this->assertSame('adam-leak-form-agency', $agency->name);
        $this->assertSame('01011112222', $agency->phone, 'the WhatsApp number from the form was lost');
        $this->assertSame(2, (int) $agency->type);
        $this->assertNotEmpty($agency->img, 'the generated letter avatar was lost');

        $this->assertSame(
            'approved',
            (string) DB::table('form_requests')->where('id', $form->id)->value('status'),
            'the form was not marked approved'
        );
        $this->assertSame(
            3,
            (int) DB::table('users')->where('id', $applicant->id)->value('type_user'),
            'the shipping-agent role was not granted'
        );
    }

    /**
     * The hook this test used to pin is gone: the read moved onto the two
     * controllers that own the switch screens. So a save() carrying the field
     * must now apply nothing -- the approval path and the panel path stop
     * sharing a back door.
     *
     * The panel's legitimate grant did not disappear with the hook; it is
     * covered end-to-end against the real controllers (platform grid, country
     * portal, region portal) in ShippingAgencyHookRootFixTest.
     */
    public function test_a_save_carrying_the_field_no_longer_grants_charge_rights(): void
    {
        $agencyId = $this->shippingAgency($this->user('hook-owner')->id);

        $this->app['request']->merge(['charge_agency' => 1]);
        ShippingAgency::find($agencyId)->save();

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'a bare save must not grant charge rights from the request'
        );
    }
}
