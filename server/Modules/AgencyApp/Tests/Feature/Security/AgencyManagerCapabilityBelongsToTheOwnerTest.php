<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#100. Owner decision 2026-09-18: the
 * agencies.agency_manger_id capability - which hands an account the agency's
 * money through AuthorizesAgencyAccess::managesAgency() (the USD wallet, the
 * salary/target screens, members' gift totals, the ranking scores) - belongs
 * to the agency's OWNER and to no other account.
 *
 * This file replaces AgencyManagerReadAccessTest, which locked the opposite
 * rule: it was written when the column was read as a second, equal source of
 * that access for "the BD who runs the agency", and it proved a non-owner
 * holding the column could read everything. The column is now a mirror of
 * app_owner_id - Modules\AgencyApp\Traits\AgencyManagerMirrorsOwner on both models bound to
 * the agencies table, chk_agencies_manager_is_owner in the database
 * (2026_09_18_030000) - and managesAgency() no longer reads it at all.
 *
 * Locked here:
 *   1. the owner reads their agency's money screens;
 *   2. an in-agency admin, another agency's owner, the agency's BD, a country
 *      account and a preview account are all refused - including when their
 *      own panel row is the one being deleted, the old path that used to hand
 *      agencies to the `system_default_manger` user;
 *   3. nothing can name a non-owner: not a model write, not a request, not raw
 *      SQL.
 */
class AgencyManagerCapabilityBelongsToTheOwnerTest extends TestCase
{
    use DatabaseTransactions;

    private int $agencyA;

    private int $agencyB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);

        Cache::put('host_agency', true, 600);
        Cache::put('agencies', true, 600);

        $this->agencyA = $this->makeAgency('QA 100 Agency A');
        $this->agencyB = $this->makeAgency('QA 100 Agency B');
    }

    /** A host agency (type=1 - the global HostAgencyScope only ever sees those). */
    private function makeAgency(string $name): int
    {
        return DB::table('agencies')->insertGetId([
            'type'       => 1,
            'owner_id'   => 0,
            'name'       => $name,
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeUser(?int $agencyId, string $label): int
    {
        return DB::table('users')->insertGetId([
            'name'       => $label,
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
            'agency_id'  => $agencyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The owner seat, and with it the manager mirror: both columns move
     * together or the database refuses the row.
     */
    private function makeOwner(int $agencyId, string $label): int
    {
        $id = $this->makeUser($agencyId, $label);
        DB::table('agencies')->where('id', $agencyId)
            ->update(['app_owner_id' => $id, 'agency_manger_id' => $id]);

        return $id;
    }

    /**
     * A panel account bound to an app user. No role is attached: these are the
     * staff accounts the owner named (BD, country, preview), not platform
     * admins - isAppAdmin() answers yes only for the 'admin' role.
     */
    private function makeStaff(string $type, string $label, array $attrs = []): int
    {
        $userId = $this->makeUser(null, $label);

        DB::table('admin_users')->insert(array_merge([
            'email'   => 'qa100-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => $label,
            'type'       => $type,
            'app_id'     => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));

        return $userId;
    }

    private function actAs(int $userId): void
    {
        Sanctum::actingAs(User::find($userId));
    }

    /**
     * The money and other-people's-numbers screens, all behind managesAgency().
     * stars/{id} and admins/{id} are deliberately absent: they are the two
     * buttons on the visit-an-agency screen and are public to every signed-in
     * account since 2026-09-14 (AgencyReadAuthorizationTest).
     */
    private function moneyRoutes(int $agencyId): array
    {
        return [
            'details'        => "/api/agencies/details/{$agencyId}",
            'heroes'         => "/api/agencies/heroes/{$agencyId}",
            'history'        => "/api/agencies/history/{$agencyId}",
            'target-details' => "/api/agencies/target-details/{$agencyId}",
        ];
    }

    private function assertReads(int $agencyId, string $who): void
    {
        foreach ($this->moneyRoutes($agencyId) as $name => $url) {
            $this->assertSame(200, $this->getJson($url)->getStatusCode(), "{$name} refused {$who}");
        }
    }

    private function assertRefused(int $agencyId, string $who): void
    {
        foreach ($this->moneyRoutes($agencyId) as $name => $url) {
            $this->assertSame(403, $this->getJson($url)->getStatusCode(), "{$name} served the agency's money to {$who}");
        }
    }

    private function managerOf(int $agencyId): ?int
    {
        $value = DB::table('agencies')->where('id', $agencyId)->value('agency_manger_id');

        return $value === null ? null : (int) $value;
    }

    // ------------------------------------------------------------ the owner

    public function test_the_owner_reads_the_money_screens_of_their_agency(): void
    {
        $this->actAs($this->makeOwner($this->agencyA, 'QA 100 Owner A'));

        $this->assertReads($this->agencyA, 'the agency owner');
    }

    // --------------------------------------------------------- and nobody else

    public function test_an_in_agency_admin_who_is_not_the_owner_is_refused(): void
    {
        $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        // Not a member: belongsToAgency() lets an agency's own hosts read its
        // public-facing screens, which is a different rule and not this one.
        $admin = $this->makeUser(null, 'QA 100 Agency admin');
        DB::table('agency_user_jobs')->insert([
            'user_id' => $admin, 'agency_id' => $this->agencyA, 'type' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actAs($admin);

        $this->assertRefused($this->agencyA, 'an in-agency admin');
    }

    public function test_the_owner_of_another_agency_is_refused(): void
    {
        $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        $this->actAs($this->makeOwner($this->agencyB, 'QA 100 Owner B'));

        $this->assertRefused($this->agencyA, "another agency's owner");
    }

    public function test_the_bd_of_the_agency_is_refused(): void
    {
        $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        $bdUser = $this->makeStaff('bd', 'QA 100 BD');
        $bdRow = DB::table('admin_users')->where('app_id', $bdUser)->value('id');
        DB::table('agencies')->where('id', $this->agencyA)->update(['bd_id' => $bdRow]);

        $this->actAs($bdUser);

        $this->assertRefused($this->agencyA, 'the BD who runs the agency');
    }

    public function test_a_country_account_is_refused(): void
    {
        $countryId = DB::table('countries')->insertGetId([
            'name' => 'QA100-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        DB::table('agencies')->where('id', $this->agencyA)->update(['country_id' => $countryId]);

        $this->actAs($this->makeStaff('country', 'QA 100 Country', ['country_id' => $countryId]));

        $this->assertRefused($this->agencyA, 'a country account');
    }

    public function test_a_preview_account_is_refused(): void
    {
        $this->makeOwner($this->agencyA, 'QA 100 Owner A');

        $this->actAs($this->makeStaff('preview', 'QA 100 Preview'));

        $this->assertRefused($this->agencyA, 'a preview account');
    }

    // --------------------------------------------------- the column cannot lie

    public function test_a_model_write_cannot_name_anyone_but_the_owner(): void
    {
        $owner = $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        $stranger = $this->makeUser(null, 'QA 100 Stranger');

        $agency = Agency::find($this->agencyA);
        $agency->agency_manger_id = $stranger;
        $agency->save();

        $this->assertSame($owner, $this->managerOf($this->agencyA));
    }

    public function test_a_created_agency_mirrors_its_owner_and_a_vacant_seat_stays_empty(): void
    {
        $owner = $this->makeUser(null, 'QA 100 New Owner');
        $stranger = $this->makeUser(null, 'QA 100 Stranger');

        $owned = Agency::create([
            'name' => 'QA 100 Created', 'status' => 1, 'owner_id' => 0,
            'app_owner_id' => $owner, 'agency_manger_id' => $stranger,
        ]);
        $vacant = Agency::create([
            'name' => 'QA 100 Vacant', 'status' => 1, 'owner_id' => 0,
            'agency_manger_id' => $stranger,
        ]);

        $this->assertSame($owner, $this->managerOf($owned->id));
        $this->assertNull($this->managerOf($vacant->id), 'a vacant owner seat holds the capability for nobody');
    }

    /**
     * The mirror follows a transfer: the seat is what moves, the capability
     * only ever follows it.
     */
    public function test_transferring_ownership_moves_the_capability_with_it(): void
    {
        $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        $newOwner = $this->makeUser(null, 'QA 100 Owner A2');

        $agency = Agency::find($this->agencyA);
        $agency->app_owner_id = $newOwner;
        $agency->save();

        $this->assertSame($newOwner, $this->managerOf($this->agencyA));
    }

    /**
     * Deleting a panel account used to hand every agency it was attached to -
     * their wallets and payroll - to the `system_default_manger` user
     * (Admin::boot()'s deleting hook). Ownership is permanent and belongs to
     * the owner, so nothing moves now; only the audit row is written.
     */
    public function test_deleting_a_panel_account_hands_its_agencies_to_nobody(): void
    {
        $owner = $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        $stranger = $this->makeUser(null, 'QA 100 Default manager');
        DB::table('configs')->insert([
            'name' => 'system_default_manger',
            'value' => DB::table('users')->where('id', $stranger)->value('uid'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $panelRow = $this->makeStaff('bd', 'QA 100 Owner A panel');
        DB::table('admin_users')->where('app_id', $panelRow)->update(['app_id' => $owner]);

        \App\Models\Admin::where('app_id', $owner)->first()->delete();

        $this->assertSame($owner, $this->managerOf($this->agencyA));
        $this->assertSame(0, DB::table('agencies')->where('agency_manger_id', $stranger)->count());
    }

    /**
     * The database is the last guard: it refuses the row whatever wrote it -
     * a console command, a seeder, a hand-run UPDATE on a client server.
     * Skipped, not silently passed, on an engine without CHECK support.
     */
    public function test_raw_sql_cannot_name_a_non_owner(): void
    {
        if (! $this->databaseEnforcesTheMirror()) {
            $this->markTestSkipped('this engine has no CHECK constraints; the model guard carries the rule alone');
        }

        $this->makeOwner($this->agencyA, 'QA 100 Owner A');
        $stranger = $this->makeUser(null, 'QA 100 Stranger');

        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::table('agencies')->where('id', $this->agencyA)->update(['agency_manger_id' => $stranger]);
    }

    private function databaseEnforcesTheMirror(): bool
    {
        $ddl = (array) DB::selectOne('SHOW CREATE TABLE `agencies`');

        return str_contains(implode("\n", array_map('strval', $ddl)), 'chk_agencies_manager_is_owner');
    }
}
