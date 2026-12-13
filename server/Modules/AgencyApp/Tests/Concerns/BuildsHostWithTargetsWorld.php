<?php

namespace Modules\AgencyApp\Tests\Concerns;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A small, real "host with targets" world, reusable by any test that needs an agency owner, a host who joined it, the host's earning
 * rows (this month) and the agency's earning rows (this month and last), with KNOWN amounts - so an endpoint's money fields can be pinned to
 * what was seeded rather than to what the code under test computes.
 *
 *   owner            owns the host agency (agencies.app_owner_id) and sits in it (users.agency_id)
 *   host             a host (type_user 1) of that agency, with an approved join request and a join record from the 1st of the month
 *   host earnings    ONE open row this month: earning HOST_EARNING, agency share HOST_AGENCY_SHARE, cut HOST_CUT
 *   agency earnings  this month: AGENCY_EARNING with AGENCY_CUT; last month: AGENCY_LAST_EARNING, not paid
 *   agency wallet    balance AGENCY_WALLET (available = balance - cut - pending = AGENCY_WALLET)
 *
 * Table and column names are resolved at call time (the phase-4 names when the database has them, the legacy names otherwise), so the same
 * helper serves the world before and after the rename and the test body never spells a money table or column.
 * Everything is inserted through DB::table, inside the test's own transaction (use DatabaseTransactions).
 */
trait BuildsHostWithTargetsWorld
{
    protected const HOST_EARNING = 12.5;
    protected const HOST_AGENCY_SHARE = 3.25;
    protected const HOST_CUT = 2.0;
    protected const AGENCY_EARNING = 20.0;
    protected const AGENCY_CUT = 1.5;
    protected const AGENCY_LAST_EARNING = 7.0;
    protected const AGENCY_WALLET = 40.0;

    /** the table and column names this database has: new first, legacy otherwise */
    protected function earningNames(): array
    {
        $new = Schema::hasTable('user_target_earnings');

        return [
            'user_table' => $new ? 'user_target_earnings' : 'user_sallaries', // legacy-alias
            'agency_table' => $new ? 'agency_target_earnings' : 'agency_sallaries', // legacy-alias
            'earning' => $new ? 'earning_usd' : 'sallary', // legacy-alias
            'agency_share' => $new ? 'agency_earning_usd' : 'agency_sallary', // legacy-alias
        ];
    }

    /**
     * @return array{owner: User, host: User, agency: Agency, month: int, year: int}
     */
    protected function buildHostWithTargetsWorld(int $agencyId = 974001): array
    {
        $n = $this->earningNames();
        $now = now();

        // the target engine refuses to price anyone unless diamonds + hours + days sum to 100 (RegularTarget::resolveWeights)
        foreach (['diamonds' => 60, 'hours' => 25, 'days' => 15] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => $now, 'created_at' => $now]);
        }

        $owner = User::factory()->create(['type_user' => 1]);
        $host = User::factory()->create(['type_user' => 1]);

        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $agencyId, 'name' => 'QA-WORLD-AGENCY-' . $agencyId, 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner->id,
            'phone' => '3000' . $agencyId, 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        Schema::enableForeignKeyConstraints();

        DB::table('users')->whereIn('id', [$owner->id, $host->id])->update(['agency_id' => $agencyId]);
        DB::table('agency_join_requests')->insert(['user_id' => $host->id, 'agency_id' => $agencyId, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('users_joined_agencies')->insert([
            'agency_id' => $agencyId, 'user_id' => $host->id, 'type' => 1, 'join_date' => $now->copy()->startOfMonth()->toDateString(), 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('agency_wallets')->insert(['agency_id' => $agencyId, 'balance' => self::AGENCY_WALLET, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => $now, 'updated_at' => $now]);

        DB::table($n['user_table'])->insert([
            'user_id' => $host->id, 'user_agency_id' => $agencyId, $n['earning'] => self::HOST_EARNING, $n['agency_share'] => self::HOST_AGENCY_SHARE,
            'cut_amount' => self::HOST_CUT, 'month' => $now->month, 'year' => $now->year, 'is_paid' => 0, 'is_finished' => 0,
            'period_type' => 'monthly', 'period_start' => $now->copy()->startOfMonth()->toDateString(), 'period_end' => $now->copy()->endOfMonth()->toDateString(),
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $last = $now->copy()->subMonthNoOverflow();
        DB::table($n['agency_table'])->insert([
            ['agency_id' => $agencyId, $n['earning'] => self::AGENCY_EARNING, 'cut_amount' => self::AGENCY_CUT, 'month' => $now->month, 'year' => $now->year, 'is_paid' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['agency_id' => $agencyId, $n['earning'] => self::AGENCY_LAST_EARNING, 'cut_amount' => 0, 'month' => $last->month, 'year' => $last->year, 'is_paid' => 0, 'created_at' => $last, 'updated_at' => $last],
        ]);

        return ['owner' => $owner->fresh(), 'host' => $host->fresh(), 'agency' => Agency::findOrFail($agencyId), 'month' => $now->month, 'year' => $now->year];
    }
}
