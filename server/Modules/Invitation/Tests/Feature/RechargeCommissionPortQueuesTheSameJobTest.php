<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use Modules\Wallet\Support\Recharge\NullRechargeCommission;
use Modules\Wallet\Support\Recharge\RechargeCommission;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Modules\Invitation\Jobs\ApplyChargeInvitationCommissionJob;
use Tests\TestCase;

/**
 * The charge controller used to dispatch ApplyChargeInvitationCommissionJob by name; it now hands the same three numbers to
 * the RechargeCommission port. This pins that the port queues exactly the job the controller queued (same class, same
 * 'wallet' queue, same receiver / amount / charge id, once), and that a base without the feature drops the call quietly.
 * (That nothing is dispatched before the charge commits, and that a queue outage never fails the charge, stay pinned by
 * ChargeInvitationCommissionNeverFailsTheChargeTest, which drives the real controller.)
 */
final class RechargeCommissionPortQueuesTheSameJobTest extends TestCase
{
    public function test_the_feature_binds_the_port_and_it_queues_the_job_on_the_wallet_queue_once(): void
    {
        Queue::fake();

        app(RechargeCommission::class)->dispatchForCharge(7, 100, 55, 'gateway');
        app(RechargeCommission::class)->dispatchForCharge(8, '12.5', 56, 'agency_sale');

        Queue::assertPushedOn('wallet', ApplyChargeInvitationCommissionJob::class);
        Queue::assertPushed(ApplyChargeInvitationCommissionJob::class, 2);
        $pushed = Queue::pushed(ApplyChargeInvitationCommissionJob::class)->map(fn ($j) => [$j->receiverId, $j->amount, $j->chargeId, $j->source])->all();
        $this->assertSame([[7, 100, 55, 'gateway'], [8, '12.5', 56, 'agency_sale']], $pushed);
        $this->assertSame('wallet', ApplyChargeInvitationCommissionJob::QUEUE);
    }

    public function test_a_base_without_the_feature_drops_the_call_without_throwing_and_without_queueing(): void
    {
        Queue::fake();
        Log::shouldReceive('warning')->once()->withArgs(fn ($m, $c) => str_contains($m, 'not booked') && $c['charge_id'] === 9);

        (new NullRechargeCommission())->dispatchForCharge(1, 5, 9);

        Queue::assertNothingPushed();
    }
}
