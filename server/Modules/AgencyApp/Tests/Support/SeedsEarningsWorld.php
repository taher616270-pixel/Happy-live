<?php

namespace Modules\AgencyApp\Tests\Support;

use Modules\AgencyApp\Tests\Support\EarningNames;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The world the earnings engine reads, seeded through tables whose names Phase 4 does not touch (settings, targets, users,
 * monthly_diamond_receives, live_times, users_joined_agencies ...). The earnings OUTPUT tables are read through EarningNames.
 *
 * The ladder in absolute dollars (owner 2026-11-11, c2444f44ab: a tier pays its amounts when its diamonds, hours and days are all met,
 * nothing otherwise; there is no app share). The amounts are the figures the Phase4Money literals were pinned at under the old percentage
 * model (a fraction 0.65 of 20% / 10% / 3%), so the literals stay; the host now meets all three:
 *   tier 500000 diamonds, hours 100, days 20 -> host 65.0000, agency 32.5000, BD 9.7500, app 0
 *   tier 900000 diamonds, hours 100, days 20 -> host 117.0000, agency 58.5000, BD 17.5500, app 0
 * Before, the ladder carried percentages only (turned into amounts on save: 100 / 50 / 15 at 500000) and the host missed the days:
 * under all-or-nothing he was paid 0, and every pin read 0.
 *
 * Needs the class to provide: insertAgency() (RegressionTestCase).
 */
trait SeedsEarningsWorld
{
    protected int $earnMonth;
    protected int $earnYear;

    protected function seedEarningsSettings(): void
    {
        $this->earningSetting('timezone', 'UTC');
        $this->earningSetting('diamonds', '40');
        $this->earningSetting('hours', '25');
        $this->earningSetting('days', '35');
        $this->earningSetting('moments', '10');
        $this->earningSetting('reels', '5');
        $this->earningSetting('agency_target_diamonds_per_usd', '1000');
        $this->earningSetting('all_target_or_nothing', 'false');

        $now = Carbon::now('UTC');
        $this->earnMonth = (int) $now->month;
        $this->earnYear = (int) $now->year;
    }

    protected function earningSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget($key);
    }

    protected function earningPeriodStart(): Carbon
    {
        return Carbon::create($this->earnYear, $this->earnMonth, 1, 0, 0, 0, 'UTC');
    }

    /** A real BD (admin_users): an agency with no BD pays no BD share (BdEntitlement), one whose BD has no row is a deleted BD's (bd 1.2.107) */
    protected function earningBd(): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'password' => bcrypt('x'), 'name' => 'QA earnings BD', 'type' => 'bd', 'app_id' => null, 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** One generation holding both tiers (a second startNew() would supersede the first), each with its absolute amounts. */
    protected function makeEarningLadder(int $lowerDiamonds = 500000, int $higherDiamonds = 900000): void
    {
        $row = fn (int $diamonds, array $amounts) => [
            'diamonds'      => $diamonds,
            'usd'           => 20,
            'agency_share'  => 10,
            'db_percentage' => 3,
            'host_usd'      => $amounts[0],
            'agency_usd'    => $amounts[1],
            'bd_usd'        => $amounts[2],
            'hours'         => 100,
            'days'          => 20,
            'moment'        => '2,5,3',
            'reel'          => '1,4,2',
        ];

        TargetGeneration::startNew([$row($lowerDiamonds, [65, 32.5, 9.75]), $row($higherDiamonds, [117, 58.5, 17.55])], Carbon::create(2020, 1, 1));
    }

    /** A host who met the diamonds, the hours (120 of 100) and the days (20 of 20): the whole tier is his. */
    protected function seedEarningHost(int $agencyId, int $diamonds): User
    {
        $host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => 1, 'monthly_days' => 20]);

        DB::table('users_joined_agencies')->insert([
            'agency_id' => $agencyId, 'user_id' => $host->id, 'type' => 1,
            'join_date' => $this->earningPeriodStart(), 'created_at' => $this->earningPeriodStart(), 'updated_at' => $this->earningPeriodStart(),
        ]);

        MonthlyDiamondReceive::create([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'month' => $this->earnMonth, 'year' => $this->earnYear,
            'monthly_diamond_received' => $diamonds,
        ]);

        // 20 days on the mic, 6 hours each (120 hours): the engine counts a level's days from the mic log since 1.7.75, one day at a time -
        // three sessions of 40 hours on one day were one day, and the 20 days the ladder asks paid nothing (Mariam 11-17)
        for ($d = 0; $d < 20; $d++) {
            $at = $this->earningPeriodStart()->copy()->addDays($d)->addHours(2);
            DB::table('live_times')->insert([
                'uid' => $host->id, 'user_id' => $host->id, 'start_time' => $at->timestamp,
                'end_time' => (string) $at->copy()->addHours(6)->timestamp, 'hours' => 6.00, 'days' => 1,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        return $host->fresh();
    }

    protected function setHostDiamonds(User $host, int $diamonds): void
    {
        DB::table('monthly_diamond_receives')
            ->where('user_id', $host->id)->where('month', $this->earnMonth)->where('year', $this->earnYear)
            ->update(['monthly_diamond_received' => $diamonds]);
    }

    protected function runEarningEngine(User $host): void
    {
        (new \Modules\AgencyApp\Services\Earnings\HostEarningsService($host->fresh(), month: $this->earnMonth, year: $this->earnYear))
            ->calculateTarget($this->earnMonth, $this->earnYear);
    }

    /** The host's earnings row of this month, by OLD table name. */
    protected function earningRow(int $hostId, int $agencyId): ?object
    {
        return DB::table(EarningNames::table('user_sallaries')) // legacy-alias
            ->where('user_id', $hostId)->where('user_agency_id', $agencyId)
            ->where('month', $this->earnMonth)->where('year', $this->earnYear)
            ->first();
    }

    protected function earningOf(?object $row, string $oldColumn): string
    {
        return (string) EarningNames::get($row, 'user_sallaries', $oldColumn); // legacy-alias
    }

    protected function walletBalance(int $userId): string
    {
        return number_format((float) DB::table('users_wallets')->where('user_id', $userId)->value('balance'), 4, '.', '');
    }
}
