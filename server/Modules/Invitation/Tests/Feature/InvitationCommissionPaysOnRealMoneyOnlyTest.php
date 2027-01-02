<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Invitation\Jobs\ApplyChargeInvitationCommissionJob;
use Modules\Invitation\Services\InvitationCommission;
use Modules\Wallet\Support\Recharge\RechargeCommission;
use Tests\TestCase;

/**
 * Owner 11-16: the inviter earns a commission on REAL MONEY only - a payment gateway and a purchase from a shipping agency. Admin coins, dollars of
 * earnings turned into coins, earnings of a place turned into coins, coins a user already holds, and a caller that says nothing earn nothing.
 *
 * It is an explicit ALLOWLIST (InvitationCommission::PAID_SOURCES): every source is tried, and a new source nobody listed pays nothing.
 * Which source the gateway, the agency sale, the admin charge and the two conversions hand the port is pinned where those callers live (PaymentGateways
 * RechargeCommissionSourcesTest); the gateway webhook and the agency owner selling to his own invitee are pinned in InvitationCommissionRealPathsTest. The two
 * agency-app transfers (coins already held, dollars sent) are not pinned by source in any test yet: they name SOURCE_COIN_TRANSFER / SOURCE_DOLLAR_TRANSFER in ChargeController.
 */
final class InvitationCommissionPaysOnRealMoneyOnlyTest extends TestCase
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

    /** @return array{0:User,1:User} the inviter (shows his code) and his invitee */
    private function pair(): array
    {
        $inviter = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_code_invitations')->insert(['user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return [$inviter, $invitee];
    }

    private function earned(User $inviter): int
    {
        return DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->count();
    }

    /** @return array<string, array{0:string}> */
    public static function paying(): array
    {
        return [
            'a payment gateway' => [RechargeCommission::SOURCE_GATEWAY],
            'a purchase from a shipping agency' => [RechargeCommission::SOURCE_AGENCY_SALE],
        ];
    }

    /** @return array<string, array{0:string}> */
    public static function notPaying(): array
    {
        return [
            'admin coins' => [RechargeCommission::SOURCE_ADMIN_CHARGE],
            'dollars of earnings turned into coins' => [RechargeCommission::SOURCE_EARNINGS_CONVERSION],
            'earnings of a place turned into coins' => [RechargeCommission::SOURCE_ROOM_EARNINGS],
            'coins a user already holds' => [RechargeCommission::SOURCE_COIN_TRANSFER],
            'dollars sent to a user' => [RechargeCommission::SOURCE_DOLLAR_TRANSFER],
            'a caller that says nothing' => [''],
            'a source nobody listed' => ['brand_new_source'],
            'the right name in the wrong case' => ['Gateway'],
        ];
    }

    /** @dataProvider paying */
    public function test_a_real_money_source_earns_the_inviter_his_share_booked_and_queued(string $source): void
    {
        [$inviter, $invitee] = $this->pair();

        app(InvitationCommission::class)->book($invitee->id, 1000, 9660001, $source);

        $row = DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->first();
        $this->assertNotNull($row, "{$source} must earn");
        $this->assertSame('charge_percentage', $row->source_type);
        $this->assertEquals(100, $row->amount, '10% of 1000');
        $this->assertEquals(1000, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('invited_charge'));

        Queue::fake();
        app(RechargeCommission::class)->dispatchForCharge($invitee->id, 1000, 9660002, $source);
        Queue::assertPushed(ApplyChargeInvitationCommissionJob::class, fn ($job) => $job->source === $source && $job->chargeId === 9660002);
    }

    /** @dataProvider notPaying */
    public function test_a_source_that_is_not_real_money_earns_nothing_booked_or_queued(string $source): void
    {
        [$inviter, $invitee] = $this->pair();

        app(InvitationCommission::class)->book($invitee->id, 1000, 9660003, $source);

        $this->assertSame(0, $this->earned($inviter), "'{$source}' must earn nothing");
        $this->assertEquals(0, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('invited_charge'));
        $this->assertEquals(0, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('user_percentage'));

        Queue::fake();
        app(RechargeCommission::class)->dispatchForCharge($invitee->id, 1000, 9660004, $source);
        Queue::assertNothingPushed();
    }

    public function test_the_two_ports_default_is_a_source_that_earns_nothing(): void
    {
        [$inviter, $invitee] = $this->pair();

        app(InvitationCommission::class)->book($invitee->id, 1000);
        app(InvitationCommission::class)->book($invitee->id, 1000, 9660005);

        $this->assertSame(0, $this->earned($inviter), 'a caller written before the source existed earns nothing: fail closed');
    }

    public function test_the_allowlist_is_exactly_the_two_real_money_sources(): void
    {
        $this->assertSame([RechargeCommission::SOURCE_GATEWAY, RechargeCommission::SOURCE_AGENCY_SALE], InvitationCommission::PAID_SOURCES);
    }

    public function test_a_job_queued_before_the_source_existed_is_revived_and_earns_nothing_instead_of_failing(): void
    {
        [$inviter, $invitee] = $this->pair();
        $job = new ApplyChargeInvitationCommissionJob($invitee->id, 1000, 9660006, RechargeCommission::SOURCE_GATEWAY);
        // the payload of the old shape: the same object without the field
        $full = serialize($job);
        $old = preg_replace('/s:6:"source";s:7:"gateway";/', '', $full, 1, $removed);
        $this->assertSame(1, $removed);
        preg_match('/^O:\d+:"[^"]+":(\d+):/', $full, $header);
        $old = preg_replace('/^(O:\d+:"[^"]+"):\d+:/', '${1}:' . ((int) $header[1] - 1) . ':', $old, 1);
        $this->assertStringNotContainsString('source', $old);

        $revived = unserialize($old);
        $revived->handle();

        $this->assertSame('', $revived->source);
        $this->assertSame(0, $this->earned($inviter));
    }

    // -- the job's own guarantees (they used to be pinned through the agency-app transfers, which no longer earn) ----------------------------------

    public function test_a_failed_booking_rolls_back_whole_and_a_retry_or_replay_books_once(): void
    {
        [$inviter, $invitee] = $this->pair();
        $job = new ApplyChargeInvitationCommissionJob($invitee->id, 300, 9660007, RechargeCommission::SOURCE_AGENCY_SALE);
        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && str_starts_with($query->sql, 'insert into `user_earn_invitations`')) {
                throw new \RuntimeException('QA: deadlock on the commission row');
            }
        });

        try {
            $job->handle();
            $this->fail('the armed failure did not fire');
        } catch (\RuntimeException $e) {
            $this->assertSame('QA: deadlock on the commission row', $e->getMessage());
        }
        $this->assertSame(0, $this->earned($inviter), 'a failed attempt rolls back whole');
        $this->assertEquals(0, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('user_percentage'));

        $armed = false;
        $job->handle();
        $job->handle();

        $this->assertSame(1, $this->earned($inviter), 'booked once per charge');
        $this->assertEquals(30, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->value('amount'));
        $this->assertEquals(30, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('user_percentage'));
    }

    public function test_with_the_queue_down_and_the_booking_failing_the_commission_is_kept_in_failed_jobs_and_replays_once(): void
    {
        [$inviter, $invitee] = $this->pair();
        $failedBefore = DB::table('failed_jobs')->count();
        $real = app(Dispatcher::class);
        $this->app->instance(Dispatcher::class, new class ($real) implements Dispatcher {
            public function __construct(private Dispatcher $inner)
            {
            }

            public function dispatch($command)
            {
                if ($command instanceof ApplyChargeInvitationCommissionJob) {
                    throw new \RuntimeException('QA: queue unreachable');
                }

                return $this->inner->dispatch($command);
            }

            public function dispatchSync($command, $handler = null)
            {
                return $this->inner->dispatchSync($command, $handler);
            }

            public function dispatchNow($command, $handler = null)
            {
                return $this->inner->dispatchNow($command, $handler);
            }

            public function dispatchAfterResponse($command, $handler = null)
            {
                return $this->inner->dispatchAfterResponse($command, $handler);
            }

            public function chain($jobs = null)
            {
                return $this->inner->chain($jobs);
            }

            public function hasCommandHandler($command)
            {
                return $this->inner->hasCommandHandler($command);
            }

            public function getCommandHandler($command)
            {
                return $this->inner->getCommandHandler($command);
            }

            public function pipeThrough(array $pipes)
            {
                return $this->inner->pipeThrough($pipes);
            }

            public function map(array $map)
            {
                return $this->inner->map($map);
            }
        });
        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && str_starts_with($query->sql, 'insert into `user_earn_invitations`')) {
                throw new \RuntimeException('QA: deadlock on the commission row');
            }
        });

        app(RechargeCommission::class)->dispatchForCharge($invitee->id, 300, 9660008, RechargeCommission::SOURCE_GATEWAY);
        $armed = false;

        $this->assertSame(0, $this->earned($inviter));
        $this->assertSame($failedBefore + 1, DB::table('failed_jobs')->count(), 'recorded for replay, not lost');
        $raw = json_decode((string) DB::table('failed_jobs')->orderByDesc('id')->value('payload'), true);
        $job = unserialize($raw['data']['command']);
        $this->assertSame(RechargeCommission::SOURCE_GATEWAY, $job->source, 'the replay carries the source');
        $job->handle();
        $job->handle();
        $this->assertSame(1, $this->earned($inviter));
    }
}
