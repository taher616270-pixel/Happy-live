<?php

namespace Modules\PaymentGateways\Tests\Feature\Security;

use Modules\AgencyApp\Tests\Feature\Security\AgencyHooksDoNotReadRequestTest;

use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Entities\ChargeAgency;
use Tests\TestCase;

/**
 * POST /api/agencies/update-info - the IDOR itself, not the hooks it feeds.
 *
 * Modules/SalaryTransaction/.../Api/AgencyController::update_info took
 * `agency_id` out of the BODY, resolved it with ShippingAgency::find() and then
 * Agency::find(), wrote whatever else the body carried and saved. Behind
 * `auth:sanctum` and nothing else: no owner check, no manager check, no admin
 * check. The victim was therefore ANY agency on the platform, of either type.
 *
 * AgencyHooksDoNotReadRequestTest closes one consequence of that - the three
 * request reads in Agency::boot() - and closes it only for host agencies,
 * because ShippingAgency::boot():323,333 keeps the same two reads on purpose
 * (the shipping grids are their legitimate caller). The hole underneath is
 * still open on both models, so this file attacks the ENDPOINT:
 *
 *   1. charge_agency=1  -> grants a paid charging agency, for free  (shipping)
 *   2. charge_agency=0  -> revokes a paying agency's rights         (shipping)
 *   3. appear_charger_agency -> writes a THIRD user's column        (shipping)
 *   4. name / phone / img -> defaces any agency                     (both)
 *   5. app_owner_id -> the attacker becomes the owner of any agency (both)
 *
 * Attack 5 is the ceiling: app_owner_id is the column AgencyService::update
 * authorizes against, the column get_info resolves the caller's own agency by,
 * and the column AgencyResource unlocks the wallet block with. Taking it is
 * taking the agency.
 *
 * The contract restored here is the one the rest of the agency surface already
 * states, not a new one:
 *   - AgencyService::update():390 - if app_owner_id != caller, throw
 *     api_responses.agency_app_owner - the closest analogue write.
 *   - AgencyService::editAgency():1315 - derives the agency from the SESSION
 *     (ownAgency, agency_id), never from the body.
 *   - get_info(), the READ half of this very controller (line 25), resolves by
 *     whereAppOwnerId(user id).
 * Owner, therefore - plus the platform admin, via the same isAppAdmin() the
 * AuthorizesAgencyAccess trait defines, so admin tooling is not locked out.
 * agency_manger_id is deliberately NOT admitted: get_info hands a BD nothing,
 * so no app screen can reach this endpoint as a manager.
 *
 * The reverse risk is the point of the second half of this file. The app really
 * uses this endpoint - the shipping-agency owner edits name, image, phone,
 * countries and payment gateways from it - and breaking that is worse than the
 * hole. Every surviving field is measured still writable BY THE OWNER.
 */
class AgencyUpdateInfoOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the real MySQL schema: agencies, charge_agencies, users.');
        }

        foreach (['agencies', 'users', 'charge_agencies'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Cache::flush();
    }

    private function user(string $tag, array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name'                  => 'adam-idor-' . $tag,
            'uid'                  => (string) random_int(1000000, 9999999),
            'appear_charger_agency' => 0,
            'created_at'            => now(),
            'updated_at'            => now(),
        ], $extra));

        return User::find($id);
    }

    /** type 1 = host agency (Agency), type 2 = shipping agency (ShippingAgency). */
    private function agency(int $type, ?int $ownerId = null, array $extra = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'name'         => 'adam-idor-' . $type . '-' . uniqid(),
            'type'         => $type,
            'status'       => 1,
            'is_frozen'    => 0,
            'app_owner_id' => $ownerId,
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $extra));
    }

    /**
     * A real Sanctum device-session token, not Sanctum::actingAs(): the API
     * group runs checkLatestToken, which rejects a token whose primary key is
     * null - which is what a transient acting-as token has.
     */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('adam-idor')->plainTextToken];
    }

    private function row(int $agencyId)
    {
        return DB::table('agencies')->where('id', $agencyId)->first();
    }

    /**
     * The suite database ships `countries` empty, and a skipped test is not a
     * green one (phpunit.xml sets failOnSkipped), so the row is made here.
     */
    private function countryId(): int
    {
        $existing = DB::table('countries')->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('countries')->insertGetId([
            'name'       => 'adam-idor-country',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------
    // THE FIVE ATTACKS. Ordinary signed-in account, real HTTP.
    // ---------------------------------------------------------------

    /**
     * 1. Buying the paid feature for free, on the model that still has the
     *    hook. charge_agencies is the flag that makes an agency a charging
     *    agency; one extra body field created the row.
     */
    public function test_a_stranger_cannot_grant_a_shipping_agency_charge_rights(): void
    {
        $agencyId = $this->agency(2, $this->user('victim-owner-1')->id);
        $attacker = $this->user('attacker-1');

        $this->assertSame(0, ChargeAgency::where('agency_id', $agencyId)->count(), 'precondition');

        $this->withHeaders($this->bearer($attacker))
            ->postJson('/api/agencies/update-info', [
                'agency_id'     => $agencyId,
                'charge_agency' => 1,
            ]);

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'a stranger must not be able to make an agency a paid charging agency'
        );
    }

    /**
     * 2. The revoke half: denial of service against a paying agency's entire
     *    charging business.
     */
    public function test_a_stranger_cannot_revoke_a_shipping_agency_charge_rights(): void
    {
        $agencyId = $this->agency(2, $this->user('victim-owner-2')->id);
        ChargeAgency::create(['agency_id' => $agencyId]);

        $this->withHeaders($this->bearer($this->user('attacker-2')))
            ->postJson('/api/agencies/update-info', [
                'agency_id'     => $agencyId,
                'charge_agency' => 0,
            ]);

        $this->assertSame(
            1,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'a stranger must not be able to revoke charge rights'
        );
    }

    /**
     * 3. The tenancy crossing. The branch does not write the agency at all - it
     *    writes users.appear_charger_agency on the agency's app_owner_id, so a
     *    request authenticated as A changed a column on B, and that column
     *    decides whether B is offered to every user in the app as a charger
     *    (ChargeAgentLookupsController, Common.php:2855).
     */
    public function test_a_stranger_cannot_flip_a_third_users_appear_charger_agency(): void
    {
        $victimOwner = $this->user('victim-owner-3', ['appear_charger_agency' => 1]);
        $agencyId    = $this->agency(2, $victimOwner->id);

        // Form encoding deliberately: the hook compares == against 1 and the
        // else-branch switches the flag OFF for anything that is not 1.
        $this->withHeaders($this->bearer($this->user('attacker-3')))
            ->post('/api/agencies/update-info', [
                'agency_id'             => $agencyId,
                'appear_charger_agency' => '0',
            ]);

        $this->assertEquals(
            1,
            DB::table('users')->where('id', $victimOwner->id)->value('appear_charger_agency'),
            'another user charger visibility must not be writable from an agency save'
        );
    }

    /**
     * 4. Defacement, and the proof that closing the hooks was not enough: name
     *    and phone are written by the CONTROLLER, on either model, with no
     *    ownership check at all.
     */
    public function test_a_stranger_cannot_rename_or_rephone_an_agency_of_either_type(): void
    {
        foreach ([1, 2] as $type) {
            $agencyId = $this->agency($type, $this->user('victim-owner-4-' . $type)->id, [
                'name'  => 'adam-idor-original-' . $type,
                'phone' => '1000000',
            ]);

            $this->withHeaders($this->bearer($this->user('attacker-4-' . $type)))
                ->postJson('/api/agencies/update-info', [
                    'agency_id' => $agencyId,
                    'name'      => 'ADAM-IDOR-DEFACED',
                    'phone'     => '9999999',
                ]);

            $row = $this->row($agencyId);

            $this->assertSame('adam-idor-original-' . $type, $row->name, "type {$type}: name");
            $this->assertSame('1000000', $row->phone, "type {$type}: phone");
        }
    }

    /**
     * 5. THE CEILING. app_owner_id was assignable from the body with no check
     *    whatsoever, on either model, so any signed-in account made itself the
     *    owner of any agency on the platform - and with it the agency wallet
     *    block (AgencyResource::toArray isOwner), its salary transfers and
     *    every endpoint that authorizes on app_owner_id.
     */
    public function test_a_stranger_cannot_make_themselves_the_owner_of_any_agency(): void
    {
        foreach ([1, 2] as $type) {
            $victimOwner = $this->user('victim-owner-5-' . $type);
            $agencyId    = $this->agency($type, $victimOwner->id);
            $attacker    = $this->user('attacker-5-' . $type);

            $this->withHeaders($this->bearer($attacker))
                ->postJson('/api/agencies/update-info', [
                    'agency_id'    => $agencyId,
                    'app_owner_id' => $attacker->id,
                ]);

            $this->assertEquals(
                $victimOwner->id,
                $this->row($agencyId)->app_owner_id,
                "type {$type}: ownership must not be transferable from an API body"
            );
        }
    }

    // ---------------------------------------------------------------
    // THE OWNER, whose screen none of the above may have broken.
    // ---------------------------------------------------------------

    /**
     * The reverse risk, field by field. This is the shipping-agency owner edit
     * screen - the whole reason the endpoint exists - and every field the fix
     * KEEPS has to still land.
     */
    public function test_the_owner_can_still_edit_their_own_shipping_agency(): void
    {
        $owner    = $this->user('legit-owner');
        $agencyId = $this->agency(2, $owner->id, [
            'name'  => 'adam-idor-before',
            'phone' => '1000000',
        ]);

        $this->withHeaders($this->bearer($owner))
            ->postJson('/api/agencies/update-info', [
                'agency_id' => $agencyId,
                'name'      => 'adam-idor-after',
                'phone'     => '2000000',
            ])
            ->assertStatus(200);

        $row = $this->row($agencyId);

        $this->assertSame('adam-idor-after', $row->name, 'the owner must still be able to rename their agency');
        $this->assertSame('2000000', $row->phone, 'the owner must still be able to change their phone');
    }

    /** The host-agency owner reaches the same endpoint through the Agency fallback. */
    public function test_the_owner_can_still_edit_their_own_host_agency(): void
    {
        $owner    = $this->user('legit-owner-host');
        $agencyId = $this->agency(1, $owner->id, ['name' => 'adam-idor-host-before']);

        $this->withHeaders($this->bearer($owner))
            ->postJson('/api/agencies/update-info', [
                'agency_id' => $agencyId,
                'name'      => 'adam-idor-host-after',
            ])
            ->assertStatus(200);

        $this->assertSame('adam-idor-host-after', $this->row($agencyId)->name);
    }

    /**
     * The relation sync on the same screen. It writes a pivot table rather than
     * `agencies`, so an ownership check placed only around save() would leave
     * it reachable - and a check placed too early would break the owner screen.
     */
    public function test_the_owner_can_still_sync_countries(): void
    {
        $owner     = $this->user('legit-owner-sync');
        $agencyId  = $this->agency(2, $owner->id);
        $countryId = $this->countryId();

        $this->withHeaders($this->bearer($owner))
            ->postJson('/api/agencies/update-info', [
                'agency_id' => $agencyId,
                'countries' => (string) $countryId,
            ])
            ->assertStatus(200);

        // a charging agent sells to anybody (owner 2026-11-16): the shipping countries are gone from the screen, so the old key is accepted and syncs nothing
        $this->assertSame(
            0,
            ShippingAgency::withoutGlobalScopes()->find($agencyId)->countries()->count(),
            'the old countries key must not write a pivot any more'
        );
    }

    /**
     * The countries sync is gone (a charging agent sells to anybody, owner 2026-11-16), so a stranger posting it is judged like any other write on the
     * agency: refused, and nothing of the same request lands (the name posted with it stays).
     */
    public function test_a_stranger_posting_countries_with_a_rename_is_refused_and_nothing_lands(): void
    {
        $agencyId  = $this->agency(2, $this->user('victim-owner-6')->id, ['name' => 'adam-idor-countries-before']);
        $countryId = $this->countryId();

        $this->withHeaders($this->bearer($this->user('attacker-6')))
            ->postJson('/api/agencies/update-info', [
                'agency_id' => $agencyId,
                'name'      => 'adam-idor-countries-after',
                'countries' => (string) $countryId,
            ])
            ->assertStatus(403);

        $this->assertSame('adam-idor-countries-before', $this->row($agencyId)->name, 'a stranger renamed the agency');
        $this->assertSame(0, ShippingAgency::withoutGlobalScopes()->find($agencyId)->countries()->count(), 'a pivot was written');
    }

    // ---------------------------------------------------------------
    // ADMINISTRATIVE FIELDS: shut for the owner too, not just for strangers.
    // ---------------------------------------------------------------

    /**
     * An owner granting their OWN agency charge_agency is a billing bypass, not
     * a tenancy break, and it survives any ownership check - the field has to
     * leave the API path entirely.
     */
    public function test_an_owner_cannot_grant_their_own_agency_charge_rights(): void
    {
        $owner    = $this->user('self-grant-owner');
        $agencyId = $this->agency(2, $owner->id);

        $this->withHeaders($this->bearer($owner))
            ->postJson('/api/agencies/update-info', [
                'agency_id'     => $agencyId,
                'name'          => 'adam-idor-self-grant',
                'charge_agency' => 1,
            ])
            ->assertStatus(200);

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'an owner must not be able to buy the charging feature by editing their own agency'
        );
        $this->assertSame(
            'adam-idor-self-grant',
            $this->row($agencyId)->name,
            'and stripping the field must not cost them the save'
        );
    }

    /** Same, for the flag that advertises them to the whole app as a charger. */
    public function test_an_owner_cannot_flip_their_own_appear_charger_agency(): void
    {
        $owner    = $this->user('self-appear-owner', ['appear_charger_agency' => 0]);
        $agencyId = $this->agency(2, $owner->id);

        $this->withHeaders($this->bearer($owner))
            ->post('/api/agencies/update-info', [
                'agency_id'             => $agencyId,
                'appear_charger_agency' => '1',
            ])
            ->assertStatus(200);

        $this->assertEquals(
            0,
            DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'),
            'charger visibility is an admin grid switch, not an API field'
        );
    }

    /** Ownership is not the owner to hand away from the app either. */
    public function test_an_owner_cannot_transfer_ownership_from_the_api(): void
    {
        $owner     = $this->user('self-transfer-owner');
        $successor = $this->user('successor');
        $agencyId  = $this->agency(2, $owner->id);

        $this->withHeaders($this->bearer($owner))
            ->postJson('/api/agencies/update-info', [
                'agency_id'    => $agencyId,
                'app_owner_id' => $successor->id,
            ])
            ->assertStatus(200);

        $this->assertEquals(
            $owner->id,
            $this->row($agencyId)->app_owner_id,
            'ownership moves through the panel and AgencyObserver, not through an app body'
        );
    }

    /** A missing agency must still answer the way it always did, not 403. */
    public function test_an_unknown_agency_id_still_answers_not_found(): void
    {
        $this->withHeaders($this->bearer($this->user('nobody')))
            ->postJson('/api/agencies/update-info', ['agency_id' => 999999999])
            ->assertStatus(200)
            ->assertJsonPath('message', __('paymentgateways::api_responses.agency_not_found'));
    }

    /**
     * A vacant owner seat is app_owner_id NULL (AgencyObserver; owner ruling
     * 2026-09-01: NULL, never 0). Nobody owns it, so nobody may edit it from
     * the app - and no user id may be coerced into matching an empty column.
     */
    public function test_an_agency_with_a_vacant_owner_seat_is_editable_by_nobody(): void
    {
        $agencyId = $this->agency(2, null, ['name' => 'adam-idor-vacant']);

        $this->withHeaders($this->bearer($this->user('passer-by')))
            ->postJson('/api/agencies/update-info', [
                'agency_id' => $agencyId,
                'name'      => 'ADAM-IDOR-CLAIMED',
            ])
            ->assertStatus(403);

        $this->assertSame('adam-idor-vacant', $this->row($agencyId)->name);
    }

    /**
     * The hook asks request()->has(), which answers from the query string as
     * well as the body, so stripping only the body would have left the whole
     * exploit one question mark away. Measured with the OWNER, because a
     * stranger is already stopped by the ownership check - this exercises the
     * second lock on its own.
     */
    public function test_the_query_string_is_not_a_way_back_in_for_charge_agency(): void
    {
        $owner    = $this->user('query-owner');
        $agencyId = $this->agency(2, $owner->id);

        $this->withHeaders($this->bearer($owner))
            ->postJson('/api/agencies/update-info?charge_agency=1', [
                'agency_id' => $agencyId,
                'name'      => 'adam-idor-query',
            ])
            ->assertStatus(200);

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'the query string is part of all() and must be stripped too'
        );
    }
}
