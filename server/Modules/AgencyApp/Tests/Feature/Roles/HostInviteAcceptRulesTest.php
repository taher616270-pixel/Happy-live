<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * An agency's invitation, accepted in the app (POST /api/action-invite-agency), is a join (Omar 11-15): it went straight to users.agency_id,
 * so the owner of a host agency who stood in none (agency_id 0) became a host in the inviting one, and a user who joined kept his old label.
 *  - Owner 11-14: the owner of a live host agency is a host in his own and in no other: his acceptance is refused with the rule's words, he
 *    is not moved and the invitation stays open.
 *  - Anyone else joins, and his label (users.type_user, is_host) is the host's, and his history row is written as an accepted join
 *    request writes it.
 */
final class HostInviteAcceptRulesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(array $columns = []): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update($columns + ['agency_id' => 0, 'is_host' => 0, 'type_user' => 0, 'is_bd' => 0]);

        return $user->fresh();
    }

    private function agency(int $owner): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-INVITE-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    /** an invitation of the agency to the user, open */
    private function invitation(int $agencyId, int $inviter, User $to): int
    {
        return (int) DB::table('agency_host_invites')->insertGetId([
            'user_invite_id' => $inviter, 'agency_id' => $agencyId, 'user_id' => $to->id, 'status' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function row(User $user): array
    {
        return array_map('intval', (array) DB::table('users')->where('id', $user->id)->first(['agency_id', 'type_user', 'is_host']));
    }

    public function test_the_owner_of_a_host_agency_accepting_another_agencys_invitation_is_refused_and_not_moved(): void
    {
        $owner = $this->user();
        $this->agency($owner->id); // his own agency; he stands in none (agency_id 0), as some rows on the servers do
        $inviter = $this->user();
        $inviting = $this->agency($inviter->id);
        $invite = $this->invitation($inviting, $inviter->id, $owner);

        Sanctum::actingAs($owner->fresh());
        $response = $this->postJson('/api/action-invite-agency', ['invite_id' => $invite, 'status' => 1]);

        $this->assertSame(__('agencyapp::api.owner_stays_host_in_his_agency'), $response->json('message'), 'the rule\'s words reach the app: ' . $response->getContent());
        $this->assertSame(['agency_id' => 0, 'type_user' => 0, 'is_host' => 0], $this->row($owner), 'he is a host in no other agency');
        $this->assertSame(0, (int) DB::table('agency_host_invites')->where('id', $invite)->value('status'), 'the invitation stays open');
        $this->assertSame(0, DB::table('users_joined_agencies')->where('user_id', $owner->id)->count(), 'no history row');
    }

    public function test_a_user_who_accepts_joins_and_carries_the_hosts_label(): void
    {
        $user = $this->user();
        $inviter = $this->user();
        $inviting = $this->agency($inviter->id);
        $invite = $this->invitation($inviting, $inviter->id, $user);

        Sanctum::actingAs($user->fresh());
        $response = $this->postJson('/api/action-invite-agency', ['invite_id' => $invite, 'status' => 1]);

        $this->assertSame(__('agencyapp::api.updated_successfully'), $response->json('message'), $response->getContent());
        $this->assertSame(['agency_id' => $inviting, 'type_user' => 1, 'is_host' => 1], $this->row($user), 'a host in the inviting agency, labelled a host');
        $this->assertSame(1, (int) DB::table('agency_host_invites')->where('id', $invite)->value('status'));
    }

    /** the joined host's history row, as an accepted join request writes it (Salim 11-15): open, as a member, in the inviting agency */
    public function test_a_user_who_accepts_gets_the_history_row_of_a_join(): void
    {
        $user = $this->user();
        $inviter = $this->user();
        $inviting = $this->agency($inviter->id);
        $invite = $this->invitation($inviting, $inviter->id, $user);

        Sanctum::actingAs($user->fresh());
        $this->postJson('/api/action-invite-agency', ['invite_id' => $invite, 'status' => 1]);

        $rows = DB::table('users_joined_agencies')->where('user_id', $user->id)->get(['agency_id', 'type', 'status', 'join_date', 'leave_date']);
        $this->assertCount(1, $rows, 'one history row');
        $this->assertSame([$inviting, 2, 'Joined'], [(int) $rows[0]->agency_id, (int) $rows[0]->type, $rows[0]->status]);
        $this->assertNotNull($rows[0]->join_date);
        $this->assertNull($rows[0]->leave_date, 'open: he is in it');
    }

    public function test_a_refused_invitation_moves_nobody(): void
    {
        $user = $this->user();
        $inviter = $this->user();
        $invite = $this->invitation($this->agency($inviter->id), $inviter->id, $user);

        Sanctum::actingAs($user->fresh());
        $this->postJson('/api/action-invite-agency', ['invite_id' => $invite, 'status' => 2]);

        $this->assertSame(['agency_id' => 0, 'type_user' => 0, 'is_host' => 0], $this->row($user));
        $this->assertSame(2, (int) DB::table('agency_host_invites')->where('id', $invite)->value('status'));
    }
}
