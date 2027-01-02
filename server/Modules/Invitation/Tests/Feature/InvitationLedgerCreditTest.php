<?php

namespace Modules\Invitation\Tests\Feature;

use Modules\Wallet\Enum\UserCoinLogType;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Invitation\Services\InvitationEarnings;
use Tests\TestCase;

/**
 * The three invitation payouts land on the LIVE balance (a stale cached user or a NULL balance must not matter) with
 * their ledger line. Moved from Wallet/CoinCreditPhase1dSitesTest, where they called the base's UserService copies.
 */
class InvitationLedgerCreditTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        DB::table('configs')->updateOrInsert(['name' => 'invitation_withdrawal_limit'], ['value' => '1000']);
        Cache::forget('all_configs');
    }

    private function user(?int $coinBalance): User
    {
        return User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => $coinBalance]);
    }

    private function earning(int $parentId, ?int $userId, string $type, string $amount): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $parentId, 'user_id' => $userId, 'source_type' => $type, 'amount' => $amount,
            'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertCredited(User $u, UserCoinLogType $type, int $before, int $coins): void
    {
        $row = DB::table('users')->where('id', $u->id)->first();
        $this->assertEquals($before + $coins, $row->coin_balance, 'the credit did not land on the live balance');
        // the badge column is the Gifts feature's: a server that has not installed it has no such column, and this feature runs without it
        if (\App\Support\SchemaProbe::hasColumn('users', 'new_gift')) {
            $this->assertEquals(1, $row->new_gift);
        }
        $this->assertNull(Cache::get("data_user_{$u->id}"), 'the cached user payload survived');
        $lines = DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', $type->value)->get();
        $this->assertCount(1, $lines);
        $this->assertEquals($coins, $lines[0]->amount);
        $this->assertEquals($before, $lines[0]->amount_before, 'the ledger "before" must be the live balance the credit landed on');
    }

    public function test_extracting_invitation_earnings_credits_a_null_balance(): void
    {
        $parent = $this->user(null);
        Cache::put("data_user_{$parent->id}", 'stale', 600);
        $this->earning($parent->id, null, 'charge_percentage', '20.00');
        $this->earning($parent->id, null, 'charge_percentage', '15.00');

        $r = app(InvitationEarnings::class)->extract($parent->id);

        $this->assertSame('success', $r['status'], json_encode($r));
        $this->assertCredited($parent, UserCoinLogType::INVITATION_CHARGE_EARNINGS, 0, 35);
    }
}
