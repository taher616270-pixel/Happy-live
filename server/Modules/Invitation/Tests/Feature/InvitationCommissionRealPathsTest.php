<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Invitation\Services\InvitationCommission;
use Modules\Invitation\Services\InvitationEarnings;
use Modules\Wallet\Entities\CoinLog;
use Modules\Wallet\Support\Recharge\RechargeCommission;
use Tests\TestCase;

/**
 * Three things the source allowlist test does not reach (the review of 1.4.1):
 *  - the gateway WEBHOOK path (Stripe, PayPal, Codapay and NowPayments all end in PaymentTrait::processUserPayment): a pending coin_log paid twice books ONE
 *    commission of 10%, through the real code, not a spy;
 *  - the owner's decision that the old first_join_reward_* rows an old server left unclaimed are never paid, counted or summed;
 *  - a shipping agency's owner who sells coins to his own invitee earns nothing from it (the invitee of anybody else still pays the inviter).
 * This file drives the payment entry point of another feature on purpose (InvitationHasNoEdgeToAnotherFeatureTest lets this one file do it).
 */
final class InvitationCommissionRealPathsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        foreach (['earn_from_invitation' => '10', 'invitation_code_date' => '0', 'invitation_withdrawal_limit' => '100000'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
    }

    protected function tearDown(): void
    {
        Auth::logout();
        parent::tearDown();
    }

    private function user(): User
    {
        return User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
    }

    private function link(User $inviter, User $invitee): void
    {
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        DB::table('user_code_invitations')->insert(['user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<int, object> */
    private function rows(User $inviter): array
    {
        return DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->get()->all();
    }

    public function test_a_gateway_webhook_delivered_twice_books_one_commission_of_ten_percent(): void
    {
        $inviter = $this->user();
        $invitee = $this->user();
        $this->link($inviter, $invitee);
        $log = CoinLog::create(['obtained_coins' => 5000, 'user_id' => $invitee->id, 'user_type' => User::class, 'method' => 'paypal', 'donor_id' => 0, 'donor_type' => 0, 'status' => 0, 'trx' => 'heba-' . uniqid(), 'paid_usd' => 5]);

        $gateway = new class {
            use \Modules\PaymentGateways\Traits\PaymentTrait;
        };
        $gateway->webhookPayment($log->trx, method: 'paypal');
        $gateway->webhookPayment($log->trx, method: 'paypal');

        $this->assertSame(5000, (int) DB::table('users')->where('id', $invitee->id)->value('coin_balance'), 'the payment itself is credited once');
        $rows = $this->rows($inviter);
        $this->assertCount(1, $rows, 'a webhook delivered twice books one commission');
        $this->assertSame('charge_percentage', $rows[0]->source_type);
        $this->assertEquals(500, $rows[0]->amount, '10% of 5000');
        $this->assertEquals(5000, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('invited_charge'));
        $this->assertEquals(500, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('user_percentage'));
    }

    public function test_the_old_join_reward_rows_are_never_paid_counted_or_summed(): void
    {
        $inviter = $this->user();
        $other = $this->user();
        foreach (['first_join_reward_host', 'first_join_reward_invitee'] as $type) {
            DB::table('user_earn_invitations')->insert(['parent_id' => $inviter->id, 'user_id' => $other->id, 'source_type' => $type, 'amount' => 200, 'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $earnings = app(InvitationEarnings::class);

        $summary = $earnings->summary($inviter->id);
        $this->assertEquals(0, $summary['accumulated_commission'], 'not offered');
        $this->assertEquals(0, $summary['extractable_now']);
        $this->assertEquals(0, $summary['total_earned'], 'not counted as earned');
        $this->assertEquals(0, $summary['day_earned']);

        $result = $earnings->extract($inviter->id);
        $this->assertSame('empty', $result['status']);
        $this->assertSame(0, (int) $result['claimed']);
        $this->assertSame(0, (int) DB::table('users')->where('id', $inviter->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->where('is_claimed', 1)->count(), 'the old rows stay as history, untouched');
    }

    public function test_beside_a_commission_row_only_the_commission_is_paid(): void
    {
        $inviter = $this->user();
        $other = $this->user();
        foreach (['first_join_reward_host', 'first_join_reward_invitee'] as $type) {
            DB::table('user_earn_invitations')->insert(['parent_id' => $inviter->id, 'user_id' => $other->id, 'source_type' => $type, 'amount' => 200, 'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('user_earn_invitations')->insert(['parent_id' => $inviter->id, 'user_id' => $other->id, 'source_type' => 'charge_percentage', 'amount' => 70, 'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $earnings = app(InvitationEarnings::class);

        $summary = $earnings->summary($inviter->id);
        $this->assertEquals(70, $summary['accumulated_commission']);
        $this->assertEquals(70, $summary['total_earned']);
        $this->assertEquals(70, $summary['day_earned']);

        $result = $earnings->extract($inviter->id);
        $this->assertSame('success', $result['status']);
        $this->assertSame(70, (int) $result['claimed']);
        $this->assertSame(70, (int) DB::table('users')->where('id', $inviter->id)->value('coin_balance'));
        $this->assertSame(2, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->where('is_claimed', 0)->count(), 'the two old rows are still open');
    }

    public function test_an_agency_owner_selling_to_his_own_invitee_earns_no_commission(): void
    {
        $owner = $this->user();
        $invitee = $this->user();
        $this->link($owner, $invitee);
        Auth::login($owner);

        app(InvitationCommission::class)->book($invitee->id, 10000, 0, RechargeCommission::SOURCE_AGENCY_SALE);

        $this->assertSame([], $this->rows($owner));
        $this->assertEquals(0, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('invited_charge'));
    }

    public function test_the_same_owner_still_earns_when_it_is_a_gateway_payment_of_his_invitee(): void
    {
        $owner = $this->user();
        $invitee = $this->user();
        $this->link($owner, $invitee);
        Auth::login($owner);

        app(InvitationCommission::class)->book($invitee->id, 10000, 0, RechargeCommission::SOURCE_GATEWAY);

        $this->assertCount(1, $this->rows($owner), 'the rule is about the agency sale only');
    }

    public function test_an_agency_sale_to_an_invitee_of_somebody_else_pays_that_inviter_as_usual(): void
    {
        $seller = $this->user();
        $inviter = $this->user();
        $invitee = $this->user();
        $this->link($inviter, $invitee);
        Auth::login($seller);

        app(InvitationCommission::class)->book($invitee->id, 10000, 0, RechargeCommission::SOURCE_AGENCY_SALE);

        $rows = $this->rows($inviter);
        $this->assertCount(1, $rows);
        $this->assertEquals(1000, $rows[0]->amount, '10% of 10000');
        $this->assertSame([], $this->rows($seller));
    }
}
