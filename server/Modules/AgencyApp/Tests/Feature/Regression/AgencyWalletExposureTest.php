<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Transformers\Api\V1\AgencyDetailsResource;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Helpers\WalletHelper;

/**
 * Closes the two front-end blind spots left after the 2026-08-31 agency
 * wallet unification (owner: "الوكيل يعرف كل دولار جه منين"):
 *
 *  1. GET /api/agencies/details/{id} (Modules\AgencyApp\Transformers\Api\V1\AgencyDetailsResource)
 *     never returned the agency's wallet balance at all -> the app showed
 *     "-". Now returned as `wallet_balance`, but ONLY to whoever can act on
 *     the money (app admin / owner / requestManger) -- never a plain member
 *     -- and never at all for a shipping agency (type=2 has no dollar
 *     wallet). Same authorization rule as canAccessAgency() in
 *     Modules/AgencyApp/Http/Controllers/Api/V2/AgencyAppController.php.
 *
 *  2. GET /api/agencies/wallet-log (personal wallet_logs) never shows a new
 *     agency commission, since that money now lands in agency_wallet_logs
 *     instead. GET /api/agencies/agency-wallet-log is the new endpoint
 *     reading the right table, naming the host who earned each commission
 *     (source_user_id) and the target reached. The agency is resolved from
 *     the caller's OWNERSHIP only -- an `agency_id` in the request is never
 *     read at all (same lesson as today's dailyReport() fix).
 *
 * Note on file locations: the task brief pointed at
 * Modules/AgencyApp/Transformers/AgencyDetailsResource.php, which does not
 * exist. The endpoint actually serving GET agencies/details/{id} is wired
 * through Modules/AgencyApp/Http/Controllers/Api/V2/AgencyController.php ->
 * Modules/AgencyApp/Transformers/Api/V1/AgencyDetailsResource.php -- outside this
 * agent's originally declared Modules/AgencyApp scope, but not on the
 * isolation list of files other agents own either. Fixed there; flagged
 * explicitly in the task report.
 */
class AgencyWalletExposureTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['agency_user_jobs', 'agency_wallets', 'agency_wallet_logs', 'gift_logs', 'monthly_diamond_receives', 'targets'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        if (!Schema::hasColumn('agency_wallet_logs', 'source_user_id')) {
            $this->markTestSkipped('agency_wallet_logs.source_user_id not provisioned; run `php artisan migrate --force` first.');
        }

        // /api/agencies/details/{id} answers 400 unless the agencies feature
        // flag is in the cache. The base case now starts every test with an
        // empty cache, so state the dependency here instead of inheriting a
        // flag that some earlier test — or an earlier run, the store is on
        // disk — happened to leave behind. That is how these used to pass.
        Cache::put('host_agency', 1);
    }

    // ---- fixtures -----------------------------------------------------

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function makeUserWithUid(array $attrs = []): User
    {
        $user = $this->makeUser($attrs);
        $user->forceFill(['uid' => $user->id])->save();
        return $user;
    }

    /** @return array{0: User, 1: int} */
    private function makeHostAgencyWithOwner(): array
    {
        $owner = $this->makeUserWithUid();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1]);
        $owner->forceFill(['agency_id' => $agencyId])->save();
        return [$owner, $agencyId];
    }

    private function makeMember(int $agencyId): User
    {
        return $this->makeUserWithUid(['agency_id' => $agencyId]);
    }

    private function makeRequestManager(int $agencyId): User
    {
        $manager = $this->makeUserWithUid(['agency_id' => $agencyId]);
        DB::table('agency_user_jobs')->insert([
            'agency_id'  => $agencyId,
            'user_id'    => $manager->id,
            'type'       => 'requestManger',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return $manager;
    }

    // ==================================================================
    // Gap 1: agencies/details/{id} -> wallet_balance field
    // ==================================================================

    public function test_agency_owner_sees_wallet_balance_in_details(): void
    {
        [$owner, $agencyId] = $this->makeHostAgencyWithOwner();
        AgencyWalletHelper::addBalance($agencyId, '55.50', 'agency_owner');

        $res = $this->actingAsUser($owner)->getJson('/api/agencies/details/' . $agencyId);

        $res->assertStatus(200);
        $res->assertJsonPath('data.wallet_balance', 55.5);
    }

    public function test_regular_member_never_sees_wallet_balance_field(): void
    {
        [, $agencyId] = $this->makeHostAgencyWithOwner();
        AgencyWalletHelper::addBalance($agencyId, '55.50', 'agency_owner');
        $member = $this->makeMember($agencyId);

        $res = $this->actingAsUser($member)->getJson('/api/agencies/details/' . $agencyId);

        $res->assertStatus(200);
        $res->assertJsonMissingPath('data.wallet_balance');
    }

    public function test_request_manager_sees_wallet_balance_in_details(): void
    {
        [, $agencyId] = $this->makeHostAgencyWithOwner();
        AgencyWalletHelper::addBalance($agencyId, '12.25', 'agency_owner');
        $manager = $this->makeRequestManager($agencyId);

        $res = $this->actingAsUser($manager)->getJson('/api/agencies/details/' . $agencyId);

        $res->assertStatus(200);
        $res->assertJsonPath('data.wallet_balance', 12.25);
    }

    /**
     * Exercised directly against the Resource (bypassing HTTP): a type=2
     * agency is already unreachable by id through this endpoint because
     * Modules\AgencyApp\Entities\Scopes\HostAgencyScope filters every Agency query to
     * type=1, so an HTTP round-trip would only prove the scope, not this
     * Resource's own guard. This proves the Resource's own defense-in-depth
     * holds even if it is ever reused somewhere the scope does not apply.
     */
    public function test_shipping_agency_never_exposes_wallet_balance_field_even_to_owner(): void
    {
        $owner = $this->makeUser();
        $agency = new Agency(['type' => 2, 'app_owner_id' => $owner->id]);
        $agency->id = 999999;

        $request = Request::create('/', 'GET');
        $request->setUserResolver(fn () => $owner);

        $array = (new AgencyDetailsResource($agency))->resolve($request);

        $this->assertArrayNotHasKey('wallet_balance', $array);
    }

    // ==================================================================
    // Gap 2: agencies/agency-wallet-log
    // ==================================================================

    public function test_agency_wallet_log_shows_commission_with_host_and_target(): void
    {
        [$owner, $agencyId] = $this->makeHostAgencyWithOwner();
        $host = $this->makeUserWithUid(['agency_id' => $agencyId]);
        // FIXTURE ONLY, adversarial review 2026-09-23 (#154 step 6): a raw
        // Target::create() with no generation_id is refused by
        // 2026_09_23_030000's insert-only trigger - TargetGeneration::
        // startNew() is the only way to write a tier now.
        $generation = TargetGeneration::startNew([['moment' => '0', 'reel' => '0']], now()->subHour());
        $target = $generation->tiers()->first();

        // Target::level is auto-resequenced by ascending diamonds on every
        // create/update (Modules\AgencyApp\Entities\Target::resequenceLevels) -- read back
        // the level the system actually assigned instead of assuming the
        // one passed in.
        $achievedLevel = Target::find($target->id)->level;

        WalletHelper::addAllBalancesByDiffs(
            $host->id,
            ['user_target_earning' => 30.00, 'agency_target_earning' => 12.50, 'bd_commission' => 0],
            ['user_target_earning' => 0, 'agency_target_earning' => 0, 'bd_commission' => 0],
            $agencyId,
            'sallary_update',
            $target->id
        );

        $res = $this->actingAsUser($owner)->withHeaders(['X-localization' => 'ar'])->getJson('/api/agencies/agency-wallet-log');

        $res->assertStatus(200);
        $rows = $res->json('data');
        $this->assertNotEmpty($rows);
        $row = $rows[0];
        $this->assertSame('in', $row['direction']);
        $this->assertSame($host->name, $row['host']);
        // An Arabic client still reads exactly what the hard-coded literal said.
        $this->assertSame('المستوى ' . $achievedLevel, $row['counterpart']);
        $this->assertSame(12.5, $row['amount']);
    }

    public function test_agency_id_from_request_is_ignored_scoped_to_callers_own_agency(): void
    {
        [$ownerA, ] = $this->makeHostAgencyWithOwner();
        [, $agencyB] = $this->makeHostAgencyWithOwner();
        AgencyWalletHelper::addBalance($agencyB, '999.00', 'agency_owner');

        $res = $this->actingAsUser($ownerA)->getJson('/api/agencies/agency-wallet-log?agency_id=' . $agencyB);

        $res->assertStatus(200);
        $this->assertEmpty($res->json('data'), 'agency_id from the request must be ignored entirely; agency A has no logs of its own.');
    }

    public function test_regular_member_cannot_view_agency_wallet_log(): void
    {
        [, $agencyId] = $this->makeHostAgencyWithOwner();
        $member = $this->makeMember($agencyId);

        $res = $this->actingAsUser($member)->getJson('/api/agencies/agency-wallet-log');

        $res->assertStatus(403);
    }

    public function test_new_commission_is_absent_from_old_personal_wallet_log(): void
    {
        [$owner, $agencyId] = $this->makeHostAgencyWithOwner();
        $host = $this->makeUserWithUid(['agency_id' => $agencyId]);

        WalletHelper::addAllBalancesByDiffs(
            $host->id,
            ['user_target_earning' => 5.00, 'agency_target_earning' => 40.00, 'bd_commission' => 0],
            ['user_target_earning' => 0, 'agency_target_earning' => 0, 'bd_commission' => 0],
            $agencyId,
            'sallary_update',
            77
        );

        $res = $this->actingAsUser($owner)->getJson('/api/agencies/wallet-log');

        $res->assertStatus(200);
        $this->assertEmpty($res->json('data'), "The agency commission must not appear in the owner's personal wallet_logs anymore.");
    }
}
