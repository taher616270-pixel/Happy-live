<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Models\UserDevicesHistory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET /api/add-code-invitation, answer by answer. The order of the refusals is the contract the app branches on (data.reason): a user who
 * already redeemed a code hears "already_registered" even after his 48 hours are over, not "validation_failed".
 */
final class InvitationAddCodeRefusalOrderTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0] + $attrs);
    }

    private function redeem(User $as, string $code)
    {
        Sanctum::actingAs($as);

        return $this->getJson('/api/add-code-invitation?code=' . urlencode($code));
    }

    private function links(User $invitee): int
    {
        return DB::table('user_code_invitations')->where('invited_id', $invitee->id)->count();
    }

    public function test_a_new_user_with_a_real_code_is_linked_and_nothing_is_paid(): void
    {
        // the two old reward settings still hold a number on a server that has not run the removal migration: they are not read any more
        DB::table('configs')->updateOrInsert(['name' => 'invitation_host_reward'], ['value' => '200']);
        DB::table('configs')->updateOrInsert(['name' => 'invitation_invitee_reward'], ['value' => '200']);
        \Illuminate\Support\Facades\Cache::forget('all_configs');
        $inviter = $this->user();
        $invitee = $this->user();

        $r = $this->redeem($invitee, (string) $inviter->uid);

        $r->assertOk()->assertJsonPath('data.reason', 'success')->assertJsonPath('data.code', (string) $inviter->uid);
        $this->assertArrayNotHasKey('invitee_reward', $r->json('data'));
        $this->assertSame(1, $this->links($invitee));
        $this->assertSame(0, DB::table('user_earn_invitations')->where(fn ($q) => $q->whereIn('user_id', [$invitee->id, $inviter->id])->orWhereIn('parent_id', [$invitee->id, $inviter->id]))->count(), 'accepting a code writes no earning row');
        $this->assertSame(0, DB::table('user_coin_logs')->whereIn('user_id', [$invitee->id, $inviter->id])->count(), 'and no coin ledger line');
        $this->assertSame(0, (int) DB::table('users')->where('id', $inviter->id)->value('coin_balance'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $invitee->id)->value('coin_balance'));
    }
    public function test_an_unknown_code_is_refused_with_user_not_found(): void
    {
        $invitee = $this->user();

        $this->redeem($invitee, 'no-such-code-' . uniqid())->assertStatus(404)->assertJsonPath('data.reason', 'user_not_found');
        $this->assertSame(0, $this->links($invitee));
    }

    public function test_your_own_code_is_refused(): void
    {
        $invitee = $this->user();

        $this->redeem($invitee, (string) $invitee->uid)->assertStatus(422)->assertJsonPath('data.reason', 'self_code');
        $this->assertSame(0, $this->links($invitee));
    }

    public function test_a_second_code_is_refused_as_already_registered_even_after_the_48_hours(): void
    {
        $first = $this->user();
        $second = $this->user();
        $invitee = $this->user(['created_at' => now()->subDays(5)]);
        DB::table('user_code_invitations')->insert([
            'user_id' => $first->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->redeem($invitee, (string) $second->uid)->assertStatus(409)->assertJsonPath('data.reason', 'already_registered');
        $this->assertSame(1, $this->links($invitee));
    }

    public function test_an_old_account_without_a_link_is_refused_as_outside_the_window(): void
    {
        $inviter = $this->user();
        $invitee = $this->user(['created_at' => now()->subDays(3)]);

        $this->redeem($invitee, (string) $inviter->uid)->assertStatus(422)->assertJsonPath('data.reason', 'validation_failed');
        $this->assertSame(0, $this->links($invitee));
    }

    public function test_a_device_another_account_already_used_is_refused(): void
    {
        $inviter = $this->user();
        $other = $this->user();
        $invitee = $this->user(['device_token' => 'dev-' . uniqid()]);
        UserDevicesHistory::create(['user_id' => $other->id, 'device_token' => $invitee->device_token]);

        $this->redeem($invitee, (string) $inviter->uid)->assertStatus(403)->assertJsonPath('data.reason', 'device_in_use');
        $this->assertSame(0, $this->links($invitee));
    }

    /** the app never sends these (it blocks an empty field); a hand-built request names nobody, and that is a refusal, not a server error (it was a 500) */
    public function test_a_request_without_a_usable_code_is_user_not_found_not_a_server_error(): void
    {
        $invitee = $this->user();
        Sanctum::actingAs($invitee);

        foreach (['/api/add-code-invitation', '/api/add-code-invitation?code=', '/api/add-code-invitation?code=%20%20', '/api/add-code-invitation?code[]=1', '/api/add-code-invitation?code[a][b]=1'] as $uri) {
            $this->getJson($uri)->assertStatus(404)->assertJsonPath('data.reason', 'user_not_found');
        }
        $this->assertSame(0, $this->links($invitee));
    }
}
