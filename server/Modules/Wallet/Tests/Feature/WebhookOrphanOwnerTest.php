<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\PaymentGateways\Traits\PaymentTrait;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * webhookPayment must never mark a coin_log paid (status=1) and answer
 * "success" when there is no owner row to credit. Fixtures build the broken
 * shape: a pending coin_log whose owner is a soft-deleted / non-existent agency
 * or a non-existent user.
 */
class WebhookOrphanOwnerTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use DatabaseTransactions;

    private object $payment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['agencies', 'coin_logs']);
        $this->payment = new class {
            use PaymentTrait;
        };
    }

    private function pendingLog(string $type, int $ownerId, int $coins = 5000): CoinLog
    {
        return CoinLog::create([
            'obtained_coins' => $coins,
            'user_id'        => $ownerId,
            'user_type'      => $type,
            'method'         => 'stripe',
            'donor_id'       => 0,
            'donor_type'     => 0,
            'status'         => 0,
            'trx'            => 'orphan-' . Str::random(12),
            'paid_usd'       => 10,
        ]);
    }

    /** @return array{0:?array,1:?\Throwable} */
    private function settle(CoinLog $log): array
    {
        try {
            $resp = $this->payment->webhookPayment($log->id, 'stripe');
            return [$resp->getData(true), null];
        } catch (\Throwable $e) {
            return [null, $e];
        }
    }

    private function assertNotPaidWithoutCredit(CoinLog $log, ?array $resp): void
    {
        $paid = (int) CoinLog::whereKey($log->id)->value('status') === 1;
        $said = ($resp['status'] ?? null) === true;
        $this->assertFalse(
            $paid || $said,
            'coin_log marked paid / success reported although no owner row received coins '
            . '(status=' . ($paid ? 1 : 0) . ', response=' . json_encode($resp) . ')'
        );
    }

    public function test_soft_deleted_agency_is_not_marked_paid(): void
    {
        $agency = ShippingAgency::withoutEvents(fn () => ShippingAgency::create(['name' => 'orphan-' . Str::random(5), 'coins' => 0, 'type' => 2]));
        $log = $this->pendingLog(ShippingAgency::class, $agency->id);
        $agency->delete();
        $this->assertNotNull(ShippingAgency::withTrashed()->find($agency->id)->deleted_at);

        [$resp] = $this->settle($log);

        $this->assertNotPaidWithoutCredit($log, $resp);
        $this->assertSame(0, (int) ShippingAgency::withTrashed()->find($agency->id)->coins);
    }

    public function test_nonexistent_agency_is_not_marked_paid(): void
    {
        $log = $this->pendingLog(ShippingAgency::class, 2_000_000_001);
        [$resp] = $this->settle($log);
        $this->assertNotPaidWithoutCredit($log, $resp);
    }

    public function test_nonexistent_user_is_not_marked_paid(): void
    {
        $log = $this->pendingLog(User::class, 2_000_000_002);
        [$resp] = $this->settle($log);
        $this->assertNotPaidWithoutCredit($log, $resp);
    }

    public function test_unknown_owner_type_is_not_marked_paid(): void
    {
        $log = $this->pendingLog('legacy_garbage', 7);
        [$resp] = $this->settle($log);
        $this->assertNotPaidWithoutCredit($log, $resp);
    }

    public function test_existing_agency_still_gets_credited(): void
    {
        $agency = ShippingAgency::withoutEvents(fn () => ShippingAgency::create(['name' => 'ok-' . Str::random(5), 'coins' => 100, 'type' => 2]));
        $log = $this->pendingLog(ShippingAgency::class, $agency->id, 5000);

        [$resp, $err] = $this->settle($log);

        $this->assertNull($err);
        $this->assertTrue($resp['status']);
        $this->assertSame(5100, (int) $agency->fresh()->coins);
        $this->assertSame(1, (int) $log->fresh()->status);
    }

    public function test_orphans_answer_failed_not_exception(): void
    {
        foreach ([[ShippingAgency::class, 2_000_000_001], [User::class, 2_000_000_002], ['legacy_garbage', 7]] as [$type, $id]) {
            $log = $this->pendingLog($type, $id);
            [$resp, $err] = $this->settle($log);
            $this->assertNull($err, "$type: " . ($err ? get_class($err) . ' ' . $err->getMessage() : ''));
            $this->assertSame('failed', $resp['status']);
            $this->assertSame(0, (int) $log->fresh()->status);
        }
    }

    public function test_stale_agency_instance_cannot_be_silently_skipped(): void
    {
        $agency = ShippingAgency::withoutEvents(fn () => ShippingAgency::create(['name' => 'stale-' . Str::random(5), 'coins' => 0, 'type' => 2]));
        $log = $this->pendingLog(ShippingAgency::class, $agency->id);
        $stale = ShippingAgency::find($agency->id);
        $agency->forceDelete(); // row vanishes after the owner was resolved

        $m = new \ReflectionMethod($this->payment, 'processAgencyPayment');
        $m->setAccessible(true);

        $this->expectException(\Modules\PaymentGateways\Exceptions\PaymentOwnerMissingException::class);
        $m->invoke($this->payment, $stale, $log);
    }

    public function test_stale_user_instance_cannot_be_silently_skipped(): void
    {
        $user = User::withoutEvents(fn () => User::create([
            'name' => 'stale-' . Str::random(5), 'email' => Str::uuid() . '@example.test',
            'uid' => (string) random_int(1_000_000, 9_999_999), 'coin_balance' => 0,
        ]));
        $log = $this->pendingLog(User::class, $user->id);
        $stale = User::find($user->id);
        $user->forceDelete();

        $m = new \ReflectionMethod($this->payment, 'processUserPayment');
        $m->setAccessible(true);

        $this->expectException(\Modules\PaymentGateways\Exceptions\PaymentOwnerMissingException::class);
        $m->invoke($this->payment, $stale, $log);
    }

    public function test_orphan_callback_is_logged_critical(): void
    {
        \Illuminate\Support\Facades\Log::shouldReceive('critical')->once()
            ->with('Paid gateway callback with no owner to credit', \Mockery::on(fn ($c) => isset($c['coin_log_id'], $c['method'], $c['obtained_coins'])));
        \Illuminate\Support\Facades\Log::shouldReceive('info')->zeroOrMoreTimes();
        $log = $this->pendingLog(User::class, 2_000_000_003);
        $this->settle($log);
    }
}
