<?php

namespace Modules\Profile\Tests\Feature\Social\Privileges;

use Modules\Profile\Social\Jobs\UserVisitJob;
use App\Models\User;
use Modules\Profile\Tests\Support\HidesVisitsHolders;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * R2: the profile-visit job asks the user payload key hide_visits whether the VISITOR holds "hide my visits" (type 19), and no
 * longer reaches into the store's PackAccessService. Constructor order is (visitor, profile owner).
 */
class UserVisitJobAsksThePrivilegeReaderTest extends TestCase
{
    use DatabaseTransactions;
    use HidesVisitsHolders;

    public function test_a_visitor_who_holds_hidden_visits_leaves_no_trace(): void
    {
        $hider = User::factory()->create();
        $owner = User::factory()->create();
        $this->holders([$hider->id]);

        (new UserVisitJob($hider->id, $owner->id))->handle();

        $this->assertSame(0, DB::table('profile_visitors')->where('user_id', $owner->id)->count());
    }

    public function test_a_plain_visitor_is_recorded_and_the_profile_owner_holding_it_does_not_hide_him(): void
    {
        $plain = User::factory()->create();
        $owner = User::factory()->create();
        $this->holders([$owner->id]);

        (new UserVisitJob($plain->id, $owner->id))->handle();

        $this->assertSame(1, DB::table('profile_visitors')->where('user_id', $owner->id)->where('visitor_id', $plain->id)->count());
    }
}
