<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Invitation\Services\InvitationCommission;
use Modules\Invitation\Services\InvitationEarnings;
use Tests\TestCase;

/**
 * Money review, 11-04 (mariam, b2-a): an account that was deleted (users.deleted_at) neither takes an invitation nor earns from one. Both guards are
 * the SoftDeletes scope of the User model that nothing named: putting withTrashed() on the lookup of a typed code (InvitationController) or on the
 * inviter of a booking (InvitationCommission) left every other test of the feature green. These tests plant the shape that makes each of them matter.
 */
final class InvitationDeletedAccountsEarnNothingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        foreach (['invitation_withdrawal_limit' => '100000', 'earn_from_invitation' => '10', 'invitation_host_reward' => '0', 'invitation_invitee_reward' => '0', 'invitation_code_date' => '0'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
    }

    private function deleteAccount(User $user): void
    {
        DB::table('users')->where('id', $user->id)->update(['deleted_at' => now()]);
    }

    private function redeemAs(User $as, string $code)
    {
        Sanctum::actingAs($as);

        return $this->getJson('/api/add-code-invitation?code=' . urlencode($code));
    }

    public function test_the_code_of_a_deleted_account_names_nobody_and_writes_no_link_and_no_row(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'invitation_host_reward'], ['value' => '10']);
        DB::table('configs')->updateOrInsert(['name' => 'invitation_invitee_reward'], ['value' => '5']);
        $inviter = $this->user();
        $first = $this->user();
        $second = $this->user();

        $this->redeemAs($first, (string) $inviter->id)->assertOk()->assertJsonPath('data.reason', 'success');
        $this->deleteAccount($inviter);

        $this->redeemAs($second, (string) $inviter->id)->assertStatus(404)->assertJsonPath('data.reason', 'user_not_found');

        $this->assertSame(0, DB::table('user_code_invitations')->where('invited_id', $second->id)->count(), 'a deleted inviter got an invitee');
        $this->assertSame(0, DB::table('user_earn_invitations')->where('user_id', $second->id)->count(), 'join reward rows were written for a deleted inviter');
    }

    public function test_an_inviter_deleted_after_the_link_earns_no_new_commission_and_extracts_nothing(): void
    {
        $inviter = $this->user();
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = $this->user();
        DB::table('user_code_invitations')->insert(['user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_earn_invitations')->insert([
            'parent_id' => $inviter->id, 'user_id' => $invitee->id, 'source_type' => 'charge_percentage', 'amount' => '50.00', 'charge_id' => 8801,
            'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->deleteAccount($inviter);

        app(InvitationCommission::class)->book($invitee->id, 1000, 8802, 'gateway');

        $this->assertSame(1, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->count(), 'a deleted inviter earned a new commission row');
        $this->assertEquals(0, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('user_percentage'), 'the counter of a deleted inviter moved');

        $reply = app(InvitationEarnings::class)->extract($inviter->id);

        $this->assertSame('empty', $reply['status']);
        $this->assertSame(0, (int) DB::table('users')->where('id', $inviter->id)->value('coin_balance'), 'a deleted inviter extracted');
        $this->assertSame(0, (int) DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->value('is_claimed'), 'his row was consumed');
    }
}
