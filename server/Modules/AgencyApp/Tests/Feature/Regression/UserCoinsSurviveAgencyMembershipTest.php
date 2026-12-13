<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Entities\AgencyJoinRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #1295 (owner): nothing is zeroed when a user joins or leaves an agency, neither coins nor diamonds. The user's own balance stays what it is;
 * what a member earns goes to the target diamonds (monthly_diamond_received), a different counter. UserObserver::saving and
 * AgencyJoinRequestObserver used to set users.diamond_balance = 0 on the way in and on the way out.
 */
class UserCoinsSurviveAgencyMembershipTest extends RegressionTestCase
{
    private function agency(): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'JM-' . Str::random(6), 'type' => 1, 'coins' => 0, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function holder(): User
    {
        $user = User::factory()->create(['agency_id' => 0, 'is_host' => 0]);
        DB::table('users')->where('id', $user->id)->update(['diamond_balance' => 50, 'coin_balance' => 70, 'exchange_diamonds' => 30]);

        return User::findOrFail($user->id);
    }

    private function assertBalances(int $userId, string $when): void
    {
        $row = DB::table('users')->where('id', $userId)->first(['diamond_balance', 'coin_balance', 'exchange_diamonds']);
        $this->assertEquals([50, 70, 30], [$row->diamond_balance, $row->coin_balance, $row->exchange_diamonds], $when);
    }

    public function test_a_plain_save_into_and_out_of_an_agency_keeps_every_balance(): void
    {
        $user = $this->holder();

        $user->agency_id = $this->agency();
        $user->save();
        $this->assertSame(1, (int) $user->fresh()->is_host, 'joining still makes a host');
        $this->assertBalances($user->id, 'after joining');

        $user = User::findOrFail($user->id);
        $user->agency_id = 0;
        $user->save();
        $this->assertSame(0, (int) $user->fresh()->is_host, 'leaving still ends the host');
        $this->assertBalances($user->id, 'after leaving');
    }

    public function test_the_membership_helpers_keep_every_balance(): void
    {
        $user = $this->holder();
        $agencyId = $this->agency();

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agencyId, 1);
        $this->assertBalances($user->id, 'after changeUserAgency');

        $user = User::findOrFail($user->id);
        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user);
        $this->assertBalances($user->id, 'after kickUserFromAgency');
    }

    public function test_an_accepted_join_request_keeps_every_balance(): void
    {
        $user = $this->holder();
        $request = AgencyJoinRequest::create(['user_id' => $user->id, 'agency_id' => $this->agency(), 'status' => 0]);

        $request->update(['status' => 1]);

        $this->assertBalances($user->id, 'after the join request was accepted');
    }
}
