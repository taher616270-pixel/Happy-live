<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Models\User;
use App\Models\UserDevicesHistory;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Invitation\Services\InvitationCommission;
use Modules\Invitation\Services\InvitationEarnings;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 11-16: the two fixed rewards (inviter coins, invited coins) are removed from the whole feature - fake accounts entering codes minted
 * 200 + 200 coins each, sent them as gifts to a host and withdrew them as dollars. What stays: the link made by accepting a code (and the device
 * check), and the inviter's commission on what the invitee charges.
 *
 * Every test plants the shape of the hole first: the two old settings hold 200 on the server, then runs the real route.
 */
final class InvitationHasNoFixedRewardsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        foreach (['invitation_host_reward' => '200', 'invitation_invitee_reward' => '200', 'earn_from_invitation' => '10', 'invitation_withdrawal_limit' => '100000', 'invitation_code_date' => '0'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
    }

    private function user(): User
    {
        return User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
    }

    private function coins(int $id): int
    {
        return (int) DB::table('users')->where('id', $id)->value('coin_balance');
    }

    private function actAsAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'heba-norewards-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'W', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(AdminAccount::find($adminId), 'admin');

        AppFeature::query()->updateOrCreate(['slug' => 'invite_code'], ['name' => 'invite_code', 'status' => 1]);
        Cache::forget('app_feature_status_invite_code');
    }

    public function test_the_settings_page_has_no_reward_field_and_still_has_the_commission_ones(): void
    {
        $this->actAsAdmin();

        $html = $this->get('/admin/invitation-code/settings')->assertOk()->getContent();

        foreach (['host_reward', 'invitee_reward'] as $gone) {
            $this->assertSame(0, preg_match('/name="' . $gone . '"/', $html), "the page still has the {$gone} field");
        }
        foreach (['value', 'invitation_code_date', 'invitation_withdrawal_limit'] as $stays) {
            $this->assertSame(1, preg_match('/<input[^>]*name="' . $stays . '"/', $html), "the page lost the {$stays} field");
        }
    }

    public function test_saving_the_settings_never_writes_a_reward_setting_even_when_the_request_names_one(): void
    {
        $this->actAsAdmin();
        DB::table('configs')->whereIn('name', ['invitation_host_reward', 'invitation_invitee_reward'])->delete();
        Cache::forget('all_configs');

        $this->post('/admin/invitation-code/settings', [
            'value' => '12', 'name' => 'earn_from_invitation', 'host_reward' => '999', 'invitee_reward' => '999',
            'invitation_code_date' => '3', 'invitation_withdrawal_limit' => '1000', 'content' => 'x',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('configs')->whereIn('name', ['invitation_host_reward', 'invitation_invitee_reward'])->count(), 'a reward setting was written');
        $this->assertSame('12', (string) DB::table('configs')->where('name', 'earn_from_invitation')->value('value'));
    }

    public function test_accepting_a_code_pays_the_two_sides_nothing_and_the_commission_on_a_charge_is_the_right_share(): void
    {
        $inviter = $this->user();
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = $this->user();
        Sanctum::actingAs($invitee);

        $this->getJson('/api/add-code-invitation?code=' . ($inviter->fresh()->uid ?: $inviter->id))->assertOk()->assertJsonPath('data.reason', 'success');

        $this->assertSame([0, 0], [$this->coins($inviter->id), $this->coins($invitee->id)], 'a balance moved on accepting the code');
        $this->assertSame(0, DB::table('user_coin_logs')->whereIn('user_id', [$inviter->id, $invitee->id])->count());
        $this->assertSame(0, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->count(), 'a row waits for the inviter');
        $summary = app(InvitationEarnings::class)->summary($inviter->id);
        $this->assertEquals([0, 0], [$summary['accumulated_commission'], $summary['extractable_now']]);
        $this->assertSame('empty', app(InvitationEarnings::class)->extract($inviter->id)['status']);

        // the commission is what stays: 10% of a 1000 coin charge of the invitee
        app(InvitationCommission::class)->book($invitee->id, 1000, 9990001, 'gateway');

        $row = DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->first();
        $this->assertSame('charge_percentage', $row->source_type);
        $this->assertEquals(100, $row->amount);
        $this->assertEquals(100.0, app(InvitationEarnings::class)->summary($inviter->id)['extractable_now']);
        $this->assertSame('success', app(InvitationEarnings::class)->extract($inviter->id)['status']);
        $this->assertSame([100, 0], [$this->coins($inviter->id), $this->coins($invitee->id)], 'the inviter got his 10%, the invitee nothing');
    }

    public function test_the_device_check_still_refuses_a_device_another_account_used(): void
    {
        $inviter = $this->user();
        $other = $this->user();
        $invitee = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0, 'device_token' => 'dev-' . uniqid()]);
        UserDevicesHistory::create(['user_id' => $other->id, 'device_token' => $invitee->device_token]);
        Sanctum::actingAs($invitee);

        $this->getJson('/api/add-code-invitation?code=' . ($inviter->fresh()->uid ?: $inviter->id))->assertStatus(403)->assertJsonPath('data.reason', 'device_in_use');
        $this->assertSame(0, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->count());
    }

    public function test_the_removed_rewards_are_named_nowhere_in_the_feature(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Invitation'), \FilesystemIterator::SKIP_DOTS));
        $hits = [];
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! in_array($file->getExtension(), ['php', 'json'], true) || str_contains($path, '/Tests/') || str_contains($path, '/Database/Migrations/') || str_ends_with($path, 'signature.json')) {
                continue;
            }
            $text = (string) file_get_contents($file->getPathname());
            foreach (['invitation_host_reward', 'invitation_invitee_reward', 'claimInviteeBonus', 'first_join_reward_invitee', 'bonus/claim', 'codeInvitationUses', 'code_accepted'] as $word) {
                if (str_contains($text, $word)) {
                    $hits[] = basename($path) . ': ' . $word;
                }
            }
        }
        $this->assertSame([], $hits, 'a removed reward is still named in the feature');
    }
}
