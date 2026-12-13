<?php

namespace Modules\AgencyApp\Tests\Feature\Phase4Money;

use Modules\AgencyApp\Transformers\Api\V1\AgencyResource;
use Modules\AgencyApp\Entities\Agency;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Tests\TestCase;

/**
 * Card #515, two money defects in the agency owner's cards.
 *
 * 1. GET api/agency-data -> current_target_earning. AgencyService::dataAgency() called ->sum() on the LOADED agencySalary model (a hasOne),
 *    and Model::__call forwards sum() to a fresh query on the whole table: this agency's month, last month, and every other agency's rows,
 *    added together. It must be this agency's rows of the current month only: earning - cut.
 *
 * 2. The agency card (owner block) -> salaryTransfer. The published app reads it as the agency's `usd` // legacy-alias
 *    (charge_agency_info_model.dart: usd: salaryTransfer). It was never a flag: the phase-4 codemod had renamed the string to // legacy-alias
 *    `earnings_transfer_enabled` (the users/admin_users flag), a column an agency does not have, so the field answered 0 for everybody.
 *    It was the earnings hosts transferred to the agency (agency_earning_transfers); owner 11-13 removed that transfer with the old
 *    withdrawal system, so it is the agency wallet's balance now (AgencyBalanceIsItsWalletTest). The alias key carries the same amount.
 *
 * Every amount is seeded here and pinned to a literal; the other agency's rows are there to catch a sum that is not scoped.
 */
class AgencyCardMoneyTest extends TestCase
{
    use BuildsHostWithTargetsWorld;
    use DatabaseTransactions;

    private array $world;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);

        $this->world = $this->buildHostWithTargetsWorld(975001);
    }

    private function otherAgency(int $id): int
    {
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $id, 'name' => 'QA-515-OTHER-' . $id, 'type' => 1, 'country_id' => 0, 'app_owner_id' => null, 'coins' => 0, 'phone' => '4000' . $id,
            'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        return $id;
    }

    // ---- 1. current_target_earning ------------------------------------------------------------------------------------------------

    public function test_current_target_earning_is_this_agencys_month_net_of_the_cut_and_nothing_else(): void
    {
        $other = $this->otherAgency(975002);
        // another agency, THIS month: a sum that is not scoped to the agency adds 100 - 4 = 96
        DB::table('agency_target_earnings')->insert([
            'agency_id' => $other, 'earning_usd' => 100, 'cut_amount' => 4, 'month' => $this->world['month'], 'year' => $this->world['year'],
            'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->world['owner']);
        $data = $this->getJson('api/agency-data')->assertOk()->json('data');

        // seeded: this month 20.0 earned, 1.5 cut -> 18.5 (last month's 7.0 is the other field)
        $this->assertEqualsWithDelta(18.5, $data['current_target_earning'], 0.0001, 'this agency, this month, earning minus cut');
        $this->assertEqualsWithDelta(self::AGENCY_LAST_EARNING, $data['last_month_target_earning'], 0.0001, 'last month stays in its own field');
    }

    public function test_current_target_earning_follows_the_cut(): void
    {
        DB::table('agency_target_earnings')->where('agency_id', 975001)->where('month', $this->world['month'])->update(['cut_amount' => 6.5]);

        Sanctum::actingAs($this->world['owner']);
        $data = $this->getJson('api/agency-data')->assertOk()->json('data');

        $this->assertEqualsWithDelta(13.5, $data['current_target_earning'], 0.0001, '20 - 6.5');
    }

    public function test_an_agency_with_no_row_this_month_has_zero_current_earning(): void
    {
        DB::table('agency_target_earnings')->where('agency_id', 975001)->where('month', $this->world['month'])->delete();
        $other = $this->otherAgency(975003);
        DB::table('agency_target_earnings')->insert([
            'agency_id' => $other, 'earning_usd' => 50, 'cut_amount' => 0, 'month' => $this->world['month'], 'year' => $this->world['year'],
            'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->world['owner']);
        $data = $this->getJson('api/agency-data')->assertOk()->json('data');

        $this->assertEqualsWithDelta(0.0, $data['current_target_earning'], 0.0001, 'no row of its own: 0, never another agency\'s money');
    }

    // ---- 2. salaryTransfer --------------------------------------------------------------------------------------------------------- // legacy-alias

    private function resolvedForOwner(): array
    {
        $agency = Agency::withoutGlobalScopes()->findOrFail(975001);
        $request = Request::create('/api/x', 'GET');
        Sanctum::actingAs($this->world['owner']);
        $request->setUserResolver(fn () => $this->world['owner']);

        return json_decode(json_encode((new AgencyResource($agency))->resolve($request)), true);
    }

    public function test_salary_transfer_is_the_agencys_wallet_balance_not_a_flag(): void
    {
        // the world's wallet holds 40; 5 cut and 3 held for a withdrawal: 40 - 5 - 3 = 32
        DB::table('agency_wallets')->where('agency_id', 975001)->update(['cut_amount' => 5, 'pending_amount' => 3]);
        // another agency's wallet: must not leak in (99)
        $other = $this->otherAgency(975004);
        DB::table('agency_wallets')->insert(['agency_id' => $other, 'balance' => 99, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $payload = $this->resolvedForOwner();

        $this->assertEqualsWithDelta(32.0, (float) $payload['salaryTransfer'], 0.0001, 'the key the published app reads (as `usd`)'); // legacy-alias
        $this->assertEqualsWithDelta(32.0, (float) $payload['earning_transfer_balance_usd'], 0.0001, 'the same amount under a name that says what it is');
        $this->assertArrayNotHasKey('earnings_transfer_enabled', $payload, 'that name is the users/admin_users switch: an agency payload must not carry a dollar amount under it');
    }

    public function test_an_agency_with_an_empty_wallet_shows_zero_under_both_names(): void
    {
        DB::table('agency_wallets')->where('agency_id', 975001)->update(['balance' => 0]);

        $payload = $this->resolvedForOwner();

        $this->assertEqualsWithDelta(0.0, (float) $payload['salaryTransfer'], 0.0001); // legacy-alias
        $this->assertEqualsWithDelta(0.0, (float) $payload['earning_transfer_balance_usd'], 0.0001);
    }

    public function test_a_visitor_never_sees_the_transfer_balance(): void
    {
        $agency = Agency::withoutGlobalScopes()->findOrFail(975001);
        $visitor = \App\Models\User::factory()->create();
        $request = Request::create('/api/x', 'GET');
        Sanctum::actingAs($visitor);
        $request->setUserResolver(fn () => $visitor);

        $payload = json_decode(json_encode((new AgencyResource($agency))->resolve($request)), true);

        $this->assertArrayNotHasKey('salaryTransfer', $payload); // legacy-alias
        $this->assertArrayNotHasKey('earning_transfer_balance_usd', $payload);
        $this->assertArrayNotHasKey('dollar', $payload);
    }
}
