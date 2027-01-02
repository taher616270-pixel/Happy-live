<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Invitation\Services\InvitationCommission;
use Modules\Invitation\Services\InvitationEarnings;
use Modules\Invitation\Support\InvitationEarningHelper;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The final money review, 11-05 (mariam): four findings that did not block the merge and are closed here.
 *
 *  1. The settings form took any integer: 99999999999 in "host reward" (removed 11-16 with the other fixed reward) is more than
 *     user_earn_invitations.amount (decimal(12,2)) holds, and every redeem after it was a server error; the biggest integer PHP takes (9223372036854775807) wrapped to a NEGATIVE reward in wholeCoins.
 *  2. (the 1213 between two extracts of one user is InvitationMoneyRaceTest: it needs two processes)
 *  3. The screen offered min(everything open, the limit) while the button walks the rows and stops at the first one that passes the limit: two
 *     rows of 60 under a limit of 100 offered 100 and paid 60.
 *  4. total_earned and day_earned added the raw amounts (the fraction of a row an older form wrote) while every other number is in whole coins.
 */
final class InvitationFinalReviewTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('stop_invite_code', '0');
        foreach (['invitation_withdrawal_limit' => '100000', 'earn_from_invitation' => '10', 'invitation_code_date' => '0'] as $name => $value) {
            $this->config($name, $value);
        }
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey($key));
    }

    private function config(string $name, string $value): void
    {
        DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        Cache::forget('all_configs');
    }

    private function user(int $coins = 10): User
    {
        return User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => $coins, 'updated_at' => now()->subHour()]);
    }

    private function earn(int $parent, ?int $user, string $type, string $amount, ?string $createdAt = null): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $parent, 'user_id' => $user, 'source_type' => $type, 'amount' => $amount,
            'is_claimed' => 0, 'created_at' => $createdAt ?? now(), 'updated_at' => now(),
        ]);
    }

    private function actAsAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'heba-final-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'W', 'type' => 'employee',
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

    private function form(array $over = []): array
    {
        return $over + [
            'value' => '2.5', 'name' => 'earn_from_invitation',
            'invitation_code_date' => '3', 'invitation_withdrawal_limit' => '1000', 'content' => 'x', 'content_en' => 'y',
        ];
    }

    private function stored(string $name): ?string
    {
        $v = DB::table('configs')->where('name', $name)->value('value');

        return $v === null ? null : (string) $v;
    }

    // ---------------------------------------------------------------- 1: the range of a setting

    public function test_whole_coins_is_never_negative_and_never_wraps(): void
    {
        foreach (['9223372036854775807', '99999999999999999999', '1e30', '1e999', '-0.5', '-7', 'abc', '', null] as $input) {
            $this->assertSame(0, InvitationEarningHelper::wholeCoins($input), var_export($input, true) . ' must pay nothing, not a negative or a wrapped number');
        }
        $this->assertSame(0, InvitationEarningHelper::wholeCoins('0.99'));
        $this->assertSame(5, InvitationEarningHelper::wholeCoins('5.99'));
        $this->assertSame(8000000000000000, InvitationEarningHelper::wholeCoins('8000000000000000.00'), 'a row near the top of the owner range (9e15) still pays its coins');
    }

    public function test_the_settings_form_refuses_a_limit_the_amount_column_cannot_hold_and_takes_the_top_of_the_range(): void
    {
        $this->actAsAdmin();
        $names = ['invitation_withdrawal_limit' => 'invitation_withdrawal_limit'];

        foreach ($names as $field => $config) {
            foreach (['9000000000000001', '99999999999999999', '9223372036854775807'] as $tooBig) {
                $this->post('/admin/invitation-code/settings', $this->form([$field => $tooBig]))->assertSessionHasErrors($field);
                $this->assertNotSame($tooBig, $this->stored($config), "{$field}: the panel stored {$tooBig}");
            }
        }
        $this->post('/admin/invitation-code/settings', $this->form(['invitation_code_date' => '36501']))->assertSessionHasErrors('invitation_code_date');
        $this->assertNotSame('36501', $this->stored('invitation_code_date'));

        // the top of each range is valid
        $this->post('/admin/invitation-code/settings', $this->form([
            'invitation_withdrawal_limit' => '9000000000000000', 'invitation_code_date' => '36500',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('9000000000000000', $this->stored('invitation_withdrawal_limit'));
        $this->assertSame('36500', $this->stored('invitation_code_date'));
    }

    public function test_a_redeem_under_an_old_reward_setting_stored_above_the_column_is_not_a_server_error_and_writes_no_reward(): void
    {
        // a server that has not run the removal migration yet still holds the two old numbers; they are not read any more
        $this->config('invitation_host_reward', '99999999999');
        $this->config('invitation_invitee_reward', '5000000000');
        $inviter = $this->user();
        $invitee = $this->user();
        Sanctum::actingAs($invitee);

        $res = $this->getJson('/api/add-code-invitation?code=' . $inviter->id);

        $this->assertLessThan(500, $res->getStatusCode(), $res->getContent());
        $this->assertSame(1, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->count(), 'the link is made');
        $this->assertSame(0, DB::table('user_earn_invitations')->where('user_id', $invitee->id)->count(), 'and no reward row');
    }

    public function test_a_commission_is_booked_under_a_days_setting_nobody_could_save_now(): void
    {
        $this->config('invitation_code_date', '99999999999');
        $inviter = $this->user();
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = $this->user();
        DB::table('user_code_invitations')->insert(['user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        app(InvitationCommission::class)->book($invitee->id, 1000, 9701, 'gateway');

        $this->assertEquals(100, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->value('amount'));
    }

    // ---------------------------------------------------------------- 3: the screen says what the button pays

    public function test_the_screen_offers_what_the_button_pays_when_the_limit_splits_the_rows(): void
    {
        $this->config('invitation_withdrawal_limit', '100');
        $parent = $this->user(0);
        $this->earn($parent->id, null, 'charge_percentage', '60');
        $this->earn($parent->id, null, 'charge_percentage', '60');
        $ledger = app(InvitationEarnings::class);

        $summary = $ledger->summary($parent->id);

        $this->assertEquals(120, $summary['accumulated_commission'], 'everything open');
        $this->assertEquals(60, $summary['extractable_now'], 'one press pays the first row and stops at the second');
        $paid = $ledger->extract($parent->id);
        $this->assertSame(60, $paid['claimed']);
        $this->assertEquals($summary['extractable_now'], $paid['claimed']);
        $this->assertEquals(60, $ledger->summary($parent->id)['extractable_now'], 'and the next press pays the other');
    }

    public function test_the_screen_offers_nothing_when_the_first_row_alone_passes_the_limit(): void
    {
        $this->config('invitation_withdrawal_limit', '100');
        $parent = $this->user(0);
        $this->earn($parent->id, null, 'charge_percentage', '150');
        $this->earn($parent->id, null, 'charge_percentage', '10');
        $ledger = app(InvitationEarnings::class);

        $this->assertEquals(0, $ledger->summary($parent->id)['extractable_now']);
        $this->assertSame('limit_exceeded', $ledger->extract($parent->id)['status']);
    }

    public function test_the_screen_offers_the_whole_open_amount_when_it_is_under_the_limit_and_counts_the_fractions_as_the_button_does(): void
    {
        $this->config('invitation_withdrawal_limit', '100');
        $parent = $this->user(0);
        $this->earn($parent->id, null, 'charge_percentage', '0.60');
        $this->earn($parent->id, null, 'charge_percentage', '0.60');
        $this->earn($parent->id, null, 'charge_percentage', '30.90');
        $ledger = app(InvitationEarnings::class);

        $summary = $ledger->summary($parent->id);

        $this->assertEquals(30, $summary['accumulated_commission']);
        $this->assertEquals(30, $summary['extractable_now']);
        $this->assertSame(30, $ledger->extract($parent->id)['claimed']);
    }

    // ---------------------------------------------------------------- 4: the totals are in whole coins

    public function test_the_total_and_the_day_earned_are_whole_coins_row_by_row(): void
    {
        $parent = $this->user(0);
        $this->earn($parent->id, null, 'charge_percentage', '1.90');
        $this->earn($parent->id, null, 'charge_percentage', '2.90');
        $this->earn($parent->id, null, 'charge_percentage', '0.40');
        $this->earn($parent->id, null, 'charge_percentage', '7.90', now()->subDays(3)->toDateTimeString());

        $summary = app(InvitationEarnings::class)->summary($parent->id);

        $this->assertEquals(1 + 2 + 0 + 7, $summary['total_earned'], 'floor of each row: the raw sum is 13.1, which the app rounded to 13');
        $this->assertEquals(1 + 2 + 0, $summary['day_earned']);
    }
}
