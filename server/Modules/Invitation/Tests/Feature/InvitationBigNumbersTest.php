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
 * Owner rule 11-16: a coin figure holds up to 9e15 ($1 = 50 million coins on a customer). A charge of 100,000,000,000 coins is booked, read back by
 * the API and extracted whole: the commission row (decimal(20,2), was decimal(12,2) = 9,999,999,999.99 at most) and the two running totals of the
 * invitation (bigint, were double) hold it.
 */
final class InvitationBigNumbersTest extends TestCase
{
    use DatabaseTransactions;

    private const BIG = 100000000000;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        foreach (['earn_from_invitation' => '10', 'invitation_withdrawal_limit' => '9000000000000000', 'invitation_code_date' => '0'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
    }

    public function test_the_columns_are_wide_enough(): void
    {
        $type = fn (string $table, string $column) => strtolower((string) DB::selectOne('SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column])->t);

        $this->assertStringStartsWith('bigint', $type('user_code_invitations', 'invited_charge'));
        $this->assertStringStartsWith('bigint', $type('user_code_invitations', 'user_percentage'));
        $this->assertSame('decimal(20,2)', $type('user_earn_invitations', 'amount'));
    }

    public function test_a_charge_of_a_hundred_billion_coins_is_booked_read_by_the_api_and_extracted_whole(): void
    {
        $inviter = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_code_invitations')->insert(['user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        app(InvitationCommission::class)->book($invitee->id, self::BIG, 9990100, 'gateway');

        $link = DB::table('user_code_invitations')->where('invited_id', $invitee->id)->first();
        $this->assertSame(self::BIG, (int) $link->invited_charge, 'the total of the charges kept its digits');
        $this->assertSame(self::BIG / 10, (int) $link->user_percentage);
        $this->assertSame('10000000000.00', (string) DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->value('amount'), 'the commission row (it was out of range above 9,999,999,999.99)');

        Sanctum::actingAs($inviter);
        $summary = $this->getJson('/api/invitations/summary')->assertOk()->json();
        $data = $summary['data'] ?? $summary;
        $this->assertEquals(self::BIG / 10, $data['extractable_now']);
        $this->assertEquals(self::BIG / 10, $data['total_earned']);

        $reply = app(InvitationEarnings::class)->extract($inviter->id);
        $this->assertSame('success', $reply['status'], json_encode($reply));
        $this->assertSame(self::BIG / 10, (int) DB::table('users')->where('id', $inviter->id)->value('coin_balance'));
    }
}
