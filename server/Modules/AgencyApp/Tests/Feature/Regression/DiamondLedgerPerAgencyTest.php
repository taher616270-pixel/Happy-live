<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DL - Diamond ledger is per-agency, never wiped on agency change.
 *
 * Root cause: monthly_diamond_receives had a single row per (user_id, month,
 * year) shared by whichever agency the host currently belonged to, reset to 0
 * by UserHandling::resetUserAgencyData()/changeUserAgency() on every agency
 * change (plus total_diamond_received, a lifetime counter, was additionally
 * DECREMENTED by the monthly value on kick — the literal cause of a host's
 * 739,000 lifetime diamonds collapsing to ~5,000 after leaving their agency).
 *
 * Fix:
 *  - monthly_diamond_receives is now keyed (user_id, agency_id, month, year) —
 *    one row per agency the host earned diamonds in that month.
 *  - total_diamond_received is never decremented for an agency reason.
 *  - User::getMonthlyDiamondReceived() (personal) sums across every agency_id
 *    for the month; User::getMonthlyDiamondReceivedForAgency() is scoped to
 *    one agency for that agency's own target/commission calculations.
 *
 * What we prove:
 *  (1) Leaving an agency never decrements the lifetime total_diamond_received.
 *  (2) Joining a new agency starts that agency's own target at zero.
 *  (3) The host's personal progress bar still shows everything earned before
 *      the agency change, plus anything earned after.
 *  (4) A gift received in the new agency only grows that agency's row; the
 *      old agency's row is untouched.
 *  (5) "kicked from agency" and "agency changed by admin" now leave the
 *      diamond counters in an identical state (they used to diverge).
 *  (6) Creating a new agency (before admin approval) never zeroes any number.
 *  (7) One agency's target/commission calculation never sees diamonds earned
 *      in a different agency, and vice versa.
 */
class DiamondLedgerPerAgencyTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['monthly_diamond_receives', 'agencies', 'users_joined_agencies', 'user_target_earnings', 'milestones', 'user_history_rewards'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        if (!Schema::hasColumn('monthly_diamond_receives', 'agency_id')) {
            $this->markTestSkipped(
                'monthly_diamond_receives.agency_id column missing — run '
                . '2026_08_31_150000_add_agency_id_to_monthly_diamond_receives_table first.'
            );
        }
    }

    private function seedMonthlyDiamond(int $userId, int $agencyId, int $amount): void
    {
        DB::table('monthly_diamond_receives')->updateOrInsert(
            [
                'user_id' => $userId,
                'agency_id' => $agencyId,
                'month' => now()->month,
                'year' => now()->year,
            ],
            [
                'monthly_diamond_received' => $amount,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    /**
     * insertAgency() defaults app_owner_id to 0, and agencies has a UNIQUE
     * (app_owner_id, type) key — calling it twice unqualified in the same test
     * would collide. Give each fixture agency its own (unused) owner id.
     */
    private function makeAgency(): int
    {
        return $this->insertAgency(['app_owner_id' => random_int(10_000_000, 999_999_999)]);
    }

    private function monthlyDiamondFor(int $userId, int $agencyId): int
    {
        return (int) DB::table('monthly_diamond_receives')
            ->where('user_id', $userId)
            ->where('agency_id', $agencyId)
            ->where('month', now()->month)
            ->where('year', now()->year)
            ->value('monthly_diamond_received');
    }

    public function test_leaving_agency_never_decrements_lifetime_total(): void
    {
        $agencyA = $this->makeAgency();

        $host = $this->makeUser([
            'agency_id' => $agencyA,
            'type_user' => 1,
            'is_host' => 1,
            'total_diamond_received' => 700000,
        ]);
        $this->seedMonthlyDiamond($host->id, $agencyA, 700000);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($host, 1);
        $host->refresh();

        $this->assertSame(
            700000,
            (int) $host->total_diamond_received,
            'total_diamond_received is a lifetime counter — leaving an agency must never touch it.'
        );
        $this->assertSame(0, (int) $host->agency_id);

        // Agency A's own row is frozen, not deleted or reset.
        $this->assertSame(700000, $this->monthlyDiamondFor($host->id, $agencyA));
    }

    public function test_joining_new_agency_starts_its_target_at_zero_while_personal_total_survives(): void
    {
        $agencyA = $this->makeAgency();
        $agencyB = $this->makeAgency();

        $host = $this->makeUser([
            'agency_id' => 0,
            'type_user' => 0,
            'total_diamond_received' => 700000,
        ]);
        $this->seedMonthlyDiamond($host->id, $agencyA, 700000);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($host, $agencyB, 1);
        $host->refresh();

        $this->assertSame($agencyB, (int) $host->agency_id);

        // (2) Agency B's own target starts at zero — no inherited progress.
        $this->assertSame(0, $host->getMonthlyDiamondReceivedForAgency($agencyB));

        // (3) The host's personal progress bar still shows the 700K earned in A.
        $this->assertSame(700000, (int) $host->getMonthlyDiamondReceived());
        $this->assertSame(700000, (int) $host->total_diamond_received);
    }

    public function test_gift_in_new_agency_only_grows_that_agencys_row(): void
    {
        $agencyA = $this->makeAgency();
        $agencyB = $this->makeAgency();

        $host = $this->makeUser(['agency_id' => $agencyB, 'type_user' => 1]);
        $this->seedMonthlyDiamond($host->id, $agencyA, 700000);
        $this->seedMonthlyDiamond($host->id, $agencyB, 0);

        // Same helper the live gift path calls (UpdateUserWhenSendGift::update()
        // -> IncreaseDiamondJob -> incrementMonthlyDiamond), stamped with the
        // receiver's CURRENT agency at time of receipt.
        incrementMonthlyDiamond($host->id, 1200, null, $agencyB);

        $this->assertSame(1200, $this->monthlyDiamondFor($host->id, $agencyB));
        $this->assertSame(700000, $this->monthlyDiamondFor($host->id, $agencyA), 'old agency row must stay fixed');
        $this->assertSame(701200, (int) $host->getMonthlyDiamondReceived());
    }

    public function test_kick_and_change_agency_leave_identical_diamond_state(): void
    {
        $agencyA = $this->makeAgency();

        $kicked = $this->makeUser([
            'agency_id' => $agencyA, 'type_user' => 1, 'is_host' => 1,
            'total_diamond_received' => 50000,
        ]);
        $changed = $this->makeUser([
            'agency_id' => $agencyA, 'type_user' => 1, 'is_host' => 1,
            'total_diamond_received' => 50000,
        ]);
        $this->seedMonthlyDiamond($kicked->id, $agencyA, 50000);
        $this->seedMonthlyDiamond($changed->id, $agencyA, 50000);

        // Before the fix these diverged: kickUserFromAgency additionally
        // decremented total_diamond_received by the monthly value while
        // changeUserAgency did not. Both must now leave the counters alone.
        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($kicked, 1);
        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($changed, 0, 0);

        $kicked->refresh();
        $changed->refresh();

        $this->assertSame((int) $changed->total_diamond_received, (int) $kicked->total_diamond_received);
        $this->assertSame(50000, (int) $kicked->total_diamond_received);
        $this->assertSame(0, (int) $kicked->agency_id);
        $this->assertSame(0, (int) $changed->agency_id);

        // The old agency's row is frozen either way, not reset by either path.
        $this->assertSame(50000, $this->monthlyDiamondFor($kicked->id, $agencyA));
        $this->assertSame(50000, $this->monthlyDiamondFor($changed->id, $agencyA));
    }

    public function test_creating_new_agency_before_approval_does_not_zero_any_diamond(): void
    {
        $owner = $this->makeUser([
            'agency_id' => 0,
            'type_user' => 0,
            'total_diamond_received' => 5000,
        ]);
        $this->seedMonthlyDiamond($owner->id, 0, 5000);

        // Real Eloquent create() so AgencyObserver::created() actually fires —
        // this is the pre-admin-approval submission path.
        Agency::create([
            'app_owner_id' => $owner->id,
            'type' => 1,
            'name' => 'QA-DL-Agency-' . uniqid(),
        ]);

        $owner->refresh();

        $this->assertSame(5000, (int) $owner->total_diamond_received);
        $this->assertSame(5000, $this->monthlyDiamondFor($owner->id, 0));
    }

    public function test_agency_commission_never_leaks_diamonds_across_agencies(): void
    {
        $agencyA = $this->makeAgency();
        $agencyB = $this->makeAgency();

        $host = $this->makeUser(['agency_id' => $agencyB, 'type_user' => 1]);
        $this->seedMonthlyDiamond($host->id, $agencyA, 900000);
        $this->seedMonthlyDiamond($host->id, $agencyB, 100);

        // Agency A's commission calc must never see B's diamonds and vice versa.
        $this->assertSame(900000, (int) $host->getMonthlyDiamondReceivedForAgency($agencyA));
        $this->assertSame(100, (int) $host->getMonthlyDiamondReceivedForAgency($agencyB));

        // The personal (cross-agency) view is the only place the two combine.
        $this->assertSame(900100, (int) $host->getMonthlyDiamondReceived());
    }
}
