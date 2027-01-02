<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Invitation\Services\InvitationCommission;
use Modules\Invitation\Services\InvitationEarnings;
use Tests\TestCase;

/**
 * W5-fix: the emergency stop_invite_code switch used to be pinned by reading UserService/UserCommon source text; the code moved
 * to the invitation feature (wave3 #31), so the pin went red and nothing proved the stop still stops. This runs every place the
 * switch is enforced: the inviter's claim, extract, the commission booking, and the flag the invite screen reads.
 * Each one is run stopped (row = 1), fail-closed (no row at all) and open (row = 0) - open must still pay, or "stopped" proves nothing.
 */
final class InvitationStopSwitchTest extends TestCase
{
    use DatabaseTransactions;

    private function switchTo(?string $value): void
    {
        DB::table('settings')->where('key', 'stop_invite_code')->delete();
        if ($value !== null) {
            DB::table('settings')->insert(['key' => 'stop_invite_code', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        Cache::forget('stop_invite_code');
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code') . ':absent');
        Cache::forget('all_settings');
        // the JSON store is the second reader of the switch: a stale key there must not decide the test
        DB::table('configs')->updateOrInsert(['name' => 'invitation_withdrawal_limit'], ['value' => '1000']);
        DB::table('configs')->updateOrInsert(['name' => 'earn_from_invitation'], ['value' => '10']);
        DB::table('configs')->updateOrInsert(['name' => 'invitation_code_date'], ['value' => '0']);
        Cache::forget('all_configs');
    }

    private function user(int $coinBalance = 0): User
    {
        return User::factory()->create(['notification_id' => null, 'coin_balance' => $coinBalance, 'is_logout' => 1]);
    }

    private function earning(int $parentId, string $source = 'charge_percentage', ?int $userId = null): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $parentId, 'user_id' => $userId, 'source_type' => $source, 'amount' => '100.00',
            'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function coinBalance(int $id): int
    {
        return (int) DB::table('users')->where('id', $id)->value('coin_balance');
    }

    /** @return array<string, array{0: ?string}> */
    public static function stoppedStates(): array
    {
        return ['switch on' => ['1'], 'no row at all (fail-closed)' => [null]];
    }

    /** @dataProvider stoppedStates */
    public function test_extract_is_refused_when_stopped_and_runs_when_open(?string $stopped): void
    {
        $parent = $this->user(0);
        $this->earning($parent->id);
        $service = app(InvitationEarnings::class);

        $this->switchTo($stopped);
        $this->assertSame(['status' => 'stopped', 'claimed' => 0], $service->extract($parent->id));
        $this->assertSame(0, $this->coinBalance($parent->id));

        $this->switchTo('0');
        $this->assertNotSame('stopped', $service->extract($parent->id)['status']);
        $this->assertSame(100, $this->coinBalance($parent->id));
    }

    /** @dataProvider stoppedStates */
    public function test_the_commission_is_not_booked_when_stopped_and_booked_when_open(?string $stopped): void
    {
        $inviter = $this->user(0);
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = $this->user(0);
        DB::table('user_code_invitations')->insert([
            'user_id' => $inviter->id, 'invited_id' => $invitee->id,
            'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rows = fn () => DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->count();

        $this->switchTo($stopped);
        app(InvitationCommission::class)->book($invitee->id, 500, 9701, 'gateway');
        $this->assertSame(0, $rows(), 'a stopped feature booked a commission');

        $this->switchTo('0');
        app(InvitationCommission::class)->book($invitee->id, 500, 9701, 'gateway');
        $this->assertSame(1, $rows(), 'open: the same charge must book, or the stopped assertion proves nothing');
    }

    public function test_the_invite_screen_reads_the_switch_state(): void
    {
        $user = $this->user(0);
        $service = app(InvitationEarnings::class);

        $this->switchTo('1');
        $this->assertTrue($service->summary($user->id)['stop_invite_code']);
        $this->switchTo(null);
        $this->assertTrue($service->summary($user->id)['stop_invite_code'], 'a missing key reads as engaged');
        $this->switchTo('0');
        $this->assertFalse($service->summary($user->id)['stop_invite_code']);
    }
}
