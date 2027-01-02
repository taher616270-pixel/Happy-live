<?php

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Invitation\Providers\InvitationServiceProvider;
use Modules\Invitation\Services\InvitationCommission;
use Modules\Invitation\Services\InvitationEarnings;
use Tests\TestCase;

/**
 * The invitation feature's money behaviour: the commission on a charge (booked through the base's RechargeCommission
 * port), the earnings ledger and its extract, and the five routes it mounts. (Named for the period when it compared
 * the feature's copy with the base's; the base's copies are gone and these now pin the behaviour itself.)
 */
class InvitationFeatureCopyParityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        foreach (['earn_from_invitation' => '10', 'invitation_code_date' => '0', 'invitation_withdrawal_limit' => '1000'] as $k => $v) {
            DB::table('configs')->updateOrInsert(['name' => $k], ['value' => $v]);
        }
        Cache::forget('all_configs');
    }

    private function stop(bool $on): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => $on ? '1' : '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
    }

    /** @return array{0:User,1:User} inviter (shows his code) and the invitee he invited */
    private function pair(bool $showCode = true): array
    {
        $inviter = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => $showCode ? 1 : 0]);
        $invitee = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_code_invitations')->insert([
            'user_id' => $inviter->id, 'invited_id' => $invitee->id,
            'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$inviter, $invitee];
    }

    private function booked(User $inviter): array
    {
        return [
            'earn' => DB::table('user_earn_invitations')->where('parent_id', $inviter->id)
                ->orderBy('id')->get(['source_type', 'amount', 'user_charge', 'parent_percentage', 'charge_id', 'is_claimed'])
                ->map(fn ($r) => (array) $r)->all(),
            'invitation' => (array) DB::table('user_code_invitations')->where('user_id', $inviter->id)->first(['invited_charge', 'user_percentage']),
        ];
    }

    private function earning(int $parentId, ?int $userId, string $type, int $amount): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $parentId, 'user_id' => $userId, 'source_type' => $type, 'amount' => $amount,
            'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function coinBalance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    public function test_the_base_hook_books_the_commission_through_the_port_the_feature_binds(): void
    {
        $this->assertInstanceOf(InvitationCommission::class, app(\Modules\Wallet\Support\Recharge\RechargeCommission::class));
        [$inviter, $invitee] = $this->pair();

        app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $invitee->id, 500, 9001, 'gateway');

        $b = $this->booked($inviter);
        $this->assertCount(1, $b['earn']);
        $this->assertSame('charge_percentage', $b['earn'][0]['source_type']);
        $this->assertEquals(50.0, (float) $b['earn'][0]['amount']);
        $this->assertSame(9001, $b['earn'][0]['charge_id']);
        $this->assertEquals(500.0, (float) $b['invitation']['invited_charge']);
        $this->assertEquals(50.0, (float) $b['invitation']['user_percentage']);
    }

    public function test_a_replayed_charge_books_once_and_a_hidden_code_or_the_stop_switch_books_nothing(): void
    {
        [$inviter, $invitee] = $this->pair();
        $svc = app(InvitationCommission::class);
        $svc->book($invitee->id, 100, 9100, 'gateway');
        $svc->book($invitee->id, 100, 9100, 'gateway');
        $this->assertCount(1, $this->booked($inviter)['earn']);
        $this->assertEquals(100.0, (float) $this->booked($inviter)['invitation']['invited_charge']);

        [$hidden, $hiddenInvitee] = $this->pair(false);
        $svc->book($hiddenInvitee->id, 100, 9101, 'gateway');
        $this->assertSame([], $this->booked($hidden)['earn']);

        $this->stop(true);
        [$stopped, $stoppedInvitee] = $this->pair();
        $svc->book($stoppedInvitee->id, 100, 9102, 'gateway');
        $this->assertSame([], $this->booked($stopped)['earn']);
    }

    public function test_the_counters_are_one_atomic_update_each_not_a_read_add_save(): void
    {
        [, $invitee] = $this->pair();
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            if (str_starts_with($q->sql, 'update `user_code_invitations`')) {
                $sql[] = $q->sql;
            }
        });

        app(InvitationCommission::class)->book($invitee->id, 200, 9200, 'gateway');

        $this->assertCount(1, $sql);
        $this->assertStringContainsString('`invited_charge` = `invited_charge` +', $sql[0]);
        $this->assertStringContainsString('`user_percentage` = `user_percentage` +', $sql[0]);
    }

    public function test_the_ledger_summary_and_extract_answer_as_the_app_expects(): void
    {
        [$inviter, $invitee] = $this->pair();
        $this->earning($inviter->id, $invitee->id, 'charge_percentage', 40);
        $this->earning($inviter->id, $invitee->id, 'charge_percentage', 30);
        $svc = app(InvitationEarnings::class);

        $summary = $svc->summary($inviter->id);
        $this->assertEquals(70.0, $summary['accumulated_commission']);
        $this->assertArrayNotHasKey('invitee_bonus', $svc->summary($invitee->id));
        $this->assertFalse($summary['stop_invite_code']);
        $this->assertSame(1, $summary['total_invited']);

        $extract = $svc->extract($inviter->id);
        $this->assertSame('success', $extract['status']);
        $this->assertSame('empty', $svc->extract($inviter->id)['status'], 'a second extract pays nothing');

        $this->assertSame(70, $this->coinBalance($inviter->id), 'the two commissions 40 and 30');
        $this->assertSame(0, $this->coinBalance($invitee->id), 'the invitee is paid nothing');
        $this->assertSame(1, DB::table('user_coin_logs')->whereIn('user_id', [$inviter->id, $invitee->id])->count());
    }

    public function test_the_commission_is_rounded_down_and_a_sub_coin_commission_books_nothing(): void
    {
        [$inviter, $invitee] = $this->pair();
        $svc = app(InvitationCommission::class);
        $svc->book($invitee->id, 99, 9300, 'gateway');   // 9.9 -> 9
        $svc->book($invitee->id, 5, 9301, 'gateway');    // 0.5 -> nothing

        $earn = $this->booked($inviter)['earn'];
        $this->assertCount(1, $earn);
        $this->assertEquals(9.0, (float) $earn[0]['amount']);
    }

    public function test_a_legacy_booking_without_a_charge_id_still_earns_and_the_percentage_is_clamped_to_100(): void
    {
        [$inviter, $invitee] = $this->pair();
        $svc = app(InvitationCommission::class);
        $svc->book($invitee->id, 100, 0, 'gateway');
        $this->assertCount(1, $this->booked($inviter)['earn'], 'the inline callers have no charge id and must keep earning');
        $this->assertNull($this->booked($inviter)['earn'][0]['charge_id']);

        DB::table('configs')->updateOrInsert(['name' => 'earn_from_invitation'], ['value' => '250']);
        Cache::forget('all_configs');
        $svc->book($invitee->id, 100, 9400, 'gateway');
        $this->assertEquals(100.0, (float) $this->booked($inviter)['earn'][1]['amount']);
    }

    public function test_booking_never_selects_user_earn_invitations_for_update(): void
    {
        [, $invitee] = $this->pair();
        $locks = [];
        DB::listen(function ($q) use (&$locks) {
            if (preg_match('/from `user_earn_invitations`.*for update/is', $q->sql)) {
                $locks[] = $q->sql;
            }
        });

        app(InvitationCommission::class)->book($invitee->id, 100, 9500, 'gateway');

        $this->assertSame([], $locks, 'a locking read on a row that is not there is a gap lock: two charges at once deadlock');
    }

    public function test_the_inviter_is_told_once_per_booked_charge_not_on_a_replay(): void
    {
        [$inviter, $invitee] = $this->pair();
        $notifier = \Mockery::mock(\Modules\Invitation\Services\InvitationNotifier::class);
        // 10 percent of 100 charged: exactly 10 coins, to the inviter and nobody else
        $notifier->shouldReceive('UserEarnedInvitation')->once()
            ->with(\Mockery::on(fn ($u) => $u instanceof User && $u->id === $inviter->id), 10.0);
        $this->app->instance(\Modules\Invitation\Services\InvitationNotifier::class, $notifier);
        $svc = app(InvitationCommission::class);
        $svc->book($invitee->id, 100, 9600, 'gateway');
        $svc->book($invitee->id, 100, 9600, 'gateway');
    }

    public function test_a_notice_that_fails_to_send_never_undoes_the_booked_commission(): void
    {
        [$inviter, $invitee] = $this->pair();
        $broken = \Mockery::mock(\App\Services\Notifications\Notifier::class);
        $broken->shouldReceive('deliver')->atLeast()->once()->andThrow(new \RuntimeException('the push provider is down'));
        $this->app->instance(\App\Services\Notifications\Notifier::class, $broken);

        app(InvitationCommission::class)->book($invitee->id, 100, 9800, 'gateway');

        $b = $this->booked($inviter);
        $this->assertCount(1, $b['earn'], 'the commission row is there');
        $this->assertEquals(10.0, (float) $b['earn'][0]['amount']);
        $this->assertEquals(10.0, (float) $b['invitation']['user_percentage']);
    }

    public function test_an_expired_invitation_earns_nothing_and_a_zero_percentage_books_no_row(): void
    {
        [$inviter, $invitee] = $this->pair();
        DB::table('configs')->updateOrInsert(['name' => 'invitation_code_date'], ['value' => '5']);
        Cache::forget('all_configs');
        $svc = app(InvitationCommission::class);

        $svc->book($invitee->id, 100, 9700, 'gateway');
        $this->assertCount(1, $this->booked($inviter)['earn'], 'inside the window it earns');

        DB::table('user_code_invitations')->where('invited_id', $invitee->id)->update(['created_at' => now()->subDays(10)]);
        $svc->book($invitee->id, 100, 9701, 'gateway');
        $this->assertCount(1, $this->booked($inviter)['earn'], 'after the window it does not');

        DB::table('configs')->updateOrInsert(['name' => 'invitation_code_date'], ['value' => '0']);
        DB::table('configs')->updateOrInsert(['name' => 'earn_from_invitation'], ['value' => '0']);
        Cache::forget('all_configs');
        $svc->book($invitee->id, 100, 9702, 'gateway');
        $this->assertCount(1, $this->booked($inviter)['earn'], 'at 0 percent no zero row');
    }

    public function test_extract_obeys_the_stop_switch_and_the_withdrawal_limit(): void
    {
        [$inviter] = $this->pair();
        $this->earning($inviter->id, null, 'charge_percentage', 40);
        $svc = app(InvitationEarnings::class);

        DB::table('configs')->updateOrInsert(['name' => 'invitation_withdrawal_limit'], ['value' => '10']);
        Cache::forget('all_configs');
        $this->assertSame('limit_exceeded', $svc->extract($inviter->id)['status']);
        $this->assertSame(0, $this->coinBalance($inviter->id));

        $this->stop(true);
        $this->assertSame('stopped', $svc->extract($inviter->id)['status']);
    }

    public function test_the_commission_is_computed_in_decimals_not_floats(): void
    {
        [$inviter, $invitee] = $this->pair();
        DB::table('configs')->updateOrInsert(['name' => 'earn_from_invitation'], ['value' => '2.3']);
        Cache::forget('all_configs');

        app(InvitationCommission::class)->book($invitee->id, 12000, 9800, 'gateway');   // float: 275.99999999999994 -> 275

        $this->assertEquals(276.0, (float) $this->booked($inviter)['earn'][0]['amount']);
    }

    public function test_the_five_routes_the_app_calls_are_mounted_by_the_feature_and_the_five_dead_ones_are_gone(): void
    {
        $this->app->register(InvitationServiceProvider::class);
        $names = ['explain-invitation', 'user-earn-from-invitation', 'add-code-invitation', 'invitations/summary', 'invitations/extract'];

        $mine = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->getActionName(), 'Modules\Invitation\Http\Controllers\InvitationController@'));

        $this->assertCount(5, $mine);
        $this->assertEqualsCanonicalizing($names, $mine->map(fn ($r) => ltrim(preg_replace('#^api/#', '', $r->uri()), '/'))->values()->all());
        foreach ($mine as $r) {
            $this->assertContains('auth:sanctum', $r->gatherMiddleware());
            $this->assertContains('generalBan', $r->gatherMiddleware());
        }

        $all = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => ltrim(preg_replace('#^api/#', '', $r->uri()), '/'));
        foreach (['parent-statistic', 'parent-user', 'create-code-invitation', 'invitations/earnings', 'invitations/earnings/{id}/claim', 'invitations/bonus/claim'] as $dead) {
            $this->assertNotContains($dead, $all->all(), "{$dead} has no caller and must not be served");
        }
    }
}
