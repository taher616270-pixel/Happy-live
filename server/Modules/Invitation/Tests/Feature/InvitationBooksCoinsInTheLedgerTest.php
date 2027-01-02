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
 * The invitation's money is in the coin ledger (f_wallet__coin_ledger), not on a company wallet (the old wallet table is gone, 11-14): a commission is a promise
 * (a user_earn_invitations row, nothing moves), and the coins that reach the inviter when it is extracted are one ledger line, written by the wallet's CoinCredit
 * with the invitation's log type. The two old fixed rewards (removed 11-16) write no row and no line. The feature never reads or writes the old company wallet.
 */
final class InvitationBooksCoinsInTheLedgerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        foreach (['invitation_withdrawal_limit' => '100000', 'earn_from_invitation' => '10', 'invitation_code_date' => '0'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
    }

    private function user(): User
    {
        return User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
    }

    /** the ledger lines of one user for one invitation log type: [count, sum of the amounts] */
    private function ledger(int $userId, string $type): array
    {
        $q = DB::table('f_wallet__coin_ledger')->where('user_id', $userId)->where('legacy_type', $type);

        return [(clone $q)->count(), (int) (clone $q)->sum('amount')];
    }

    public function test_a_booked_commission_is_paid_to_the_ledger_when_it_is_extracted(): void
    {
        $inviter = $this->user();
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = $this->user();
        DB::table('user_code_invitations')->insert(['user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        app(InvitationCommission::class)->book($invitee->id, 1000, 9101, 'gateway');

        $row = DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->first();
        $this->assertNotNull($row, 'the 10% of 1000 was not booked');
        $this->assertEquals(100, $row->amount);
        $this->assertSame([0, 0], $this->ledger($inviter->id, 'invitation_charge_earnings'), 'booking a commission moves no coin: nothing in the ledger yet');
        $this->assertEquals([1000, 100], [DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('invited_charge'), DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('user_percentage')]);

        $reply = app(InvitationEarnings::class)->extract($inviter->id);

        $this->assertSame('success', $reply['status'], json_encode($reply));
        $this->assertSame([1, 100], $this->ledger($inviter->id, 'invitation_charge_earnings'), 'the 100 coins of the commission are one ledger line');
        $this->assertSame(100, (int) DB::table('users')->where('id', $inviter->id)->value('coin_balance'));
    }

    public function test_a_redeem_writes_no_reward_row_and_the_ledger_gets_nothing(): void
    {
        foreach (['invitation_host_reward' => '10', 'invitation_invitee_reward' => '5'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
        $inviter = $this->user();
        $invitee = $this->user();
        Sanctum::actingAs($invitee);

        $this->getJson('/api/add-code-invitation?code=' . ($inviter->fresh()->uid ?: $inviter->id))->assertOk()->assertJsonPath('data.reason', 'success');

        $this->assertSame(1, DB::table('user_code_invitations')->where('user_id', $inviter->id)->where('invited_id', $invitee->id)->count(), 'the link is the one thing a redeem writes');
        $this->assertSame(0, DB::table('user_earn_invitations')->where('user_id', $invitee->id)->count(), 'no reward row, whatever the old settings still say (10 and 5 here)');
        $this->assertSame([0, 0], $this->ledger($invitee->id, 'invitation_code'));
        $this->assertSame([0, 0], $this->ledger($inviter->id, 'invitation_charge_earnings'));

        $reply = app(InvitationEarnings::class)->extract($inviter->id);

        $this->assertSame('empty', $reply['status'], 'nothing to extract: the inviter earns only on the invitee\'s charges');
        $this->assertSame([0, 0], $this->ledger($inviter->id, 'invitation_charge_earnings'));
        $this->assertSame([0, 0], $this->ledger($invitee->id, 'invitation_code'));
    }

    public function test_the_feature_never_touches_the_old_company_wallet(): void
    {
        $hits = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Invitation'), \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/') || str_contains($path, '/Database/Migrations/') || str_contains($path, '/CHANGELOG')) {
                continue;
            }
            if (preg_match('/core' . '_wallet|Core' . 'Wallet|invitation_code' . '_wallet|InvitationWallet' . 'Helper/i', (string) file_get_contents($file->getPathname()))) {
                $hits[] = $path;
            }
        }

        $this->assertSame([], $hits, 'the company wallet is gone: the coins are in the ledger');
    }
}
