<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Adam 11-14 (P3): the unit gate is the SAME as the tiered one (UnitTargetLedger::isEligible's own rule). Since agencies 1.7.66 the tiered
 * pass prices every member of an agency, whatever his label; the unit gate still refused a member labelled 3, so a switch to units
 * stopped paying him. Both read the membership now.
 */
final class UnitTargetEligibilityFollowsTheMembershipTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_member_is_eligible_whatever_his_label_and_a_user_in_no_agency_is_not(): void
    {
        if (! class_exists(\Modules\Targets\Services\Earnings\UnitTargetLedger::class)) {
            $this->markTestSkipped('needs the targets feature');
        }
        $id = (int) User::factory()->create()->id;

        foreach ([0, 1, 2, 3, 4, 5] as $label) {
            DB::table('users')->where('id', $id)->update(['agency_id' => 7, 'type_user' => $label]);
            $this->assertTrue(\Modules\Targets\Services\Earnings\UnitTargetLedger::isEligible(User::query()->findOrFail($id)), "a member labelled {$label}");
        }
        DB::table('users')->where('id', $id)->update(['agency_id' => 0, 'type_user' => 1]);
        $this->assertFalse(\Modules\Targets\Services\Earnings\UnitTargetLedger::isEligible(User::query()->findOrFail($id)), 'a stale host label in no agency');
        $this->assertFalse(\Modules\Targets\Services\Earnings\UnitTargetLedger::isEligible(null));
    }
}
