<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Facades\CustomNotification;
use App\Models\Admin;
use Modules\Wallet\Entities\Charge;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * A charge that has moved coins may not be taken back by the message that
 * announces it.
 *
 * app(\Modules\PaymentGateways\Services\ChargeNotifier::class)->chargeAction() ends in Common::send_firebase_notification(),
 * which POSTs to fcm.googleapis.com through the Http client (Common.php:1316).
 * That client throws ConnectionException on a DNS failure, a refused connection
 * or a timeout -- and the call sat INSIDE DB::transaction() in the panel's charge
 * actions. One bad second on the wire therefore rolled back a charge that had
 * already been decided: the coins, the ledger row and the invitation commission
 * all went back, and the operator was told the charge failed.
 *
 * Measured 2026-09-07 on ChargeAction2 (the agency coin recharge screen,
 * ChargeController:168) and on UsersChargeAction (UserController:333,
 * UsersChargeController:114).
 */
class AdminChargeActionsSurviveNotificationFailureTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    private const SUPERVISOR_CONF = 'docker/jobs-supervisor.conf';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['charges', 'charge_invoices', 'admin_users', 'official_messages'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Storage::fake(\App\Helpers\Common::webDisk());

        $this->priceByConversion(ConvertRates::AGENT, 2);
        $this->priceByConversion(ConvertRates::USER, 2);
    }

    // ---------------------------------------------------------------- fixtures

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        Cache::forget($key);
    }

    /**
     * The failure this whole file is about: FCM unreachable. Http::fake()
     * intercepts the same client Common::send_firebase_notification() uses, so
     * the throw lands exactly where the real one does.
     */
    private function breakFirebase(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 6: Could not resolve host: fcm.googleapis.com');
        });
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'qa_charger_' . uniqid(),
            'password'   => bcrypt('qa-charger'),
            'name'       => 'QA Charger',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']),
            'user_id'    => $id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Admin::find($id);
    }

    /** An agency with a live owner: the owner is who the charge notification goes to. */
    private function agencyWithOwner(): ShippingAgency
    {
        $owner = User::factory()->create(['is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $owner->forceFill(['uid' => $owner->id])->save();

        // type 2: ShippingAgencyScope pins the model to the shipping agencies,
        // Agency (HostAgencyScope) to type 1. Same table, two models.
        $id = $this->insertAgency(['app_owner_id' => $owner->id, 'coins' => 0, 'type' => 2]);

        return ShippingAgency::findOrFail($id);
    }

    /**
     * What the operator actually sees. laravel-admin's Response::error() leaves
     * status = true and only the toast says "error"; status = false happens only
     * when the exception escapes the action. Both mean "you were told it
     * failed", and only the toast tells them apart from success.
     */
    private function assertOperatorWasTold(string $type, TestResponse $response, string $because): void
    {
        $response->assertStatus(200);

        $this->assertSame(
            $type,
            $response->json('toastr.type'),
            $because . "\nThe screen said: " . json_encode($response->json('toastr'), JSON_UNESCAPED_UNICODE)
        );
    }

    /** Press a panel action the way the grid does. */
    private function press(Admin $admin, string $action, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', array_merge([
                '_action' => str_replace('\\', '_', $action),
            ], $payload));
    }

    // ------------------------------------------------------------ agency charge

    public function test_a_dead_firebase_host_cannot_take_back_an_agency_charge(): void
    {
        $agency = $this->agencyWithOwner();
        $admin = $this->panelAdmin();

        $this->breakFirebase();

        $response = $this->press($admin, \Modules\PaymentGateways\Admin\Actions\ChargeAction2::class, [
            'agency_id'   => $agency->id,
            'charge_type' => 'increment',
            'amount'      => 100,
            'admin_note' => 'qa note for the charge',
        ]);

        $this->assertSame(
            100,
            (int) $agency->fresh()->coins,
            'The charge was rolled back by the notification that announces it: '
            . 'app(\Modules\PaymentGateways\Services\ChargeNotifier::class)->chargeAction() POSTs to FCM from inside DB::transaction(), '
            . 'so a network blip undoes coins the operator has already granted.'
        );

        $this->assertSame(
            1,
            Charge::where('agency_id', $agency->id)->count(),
            'The ledger row went back with the coins.'
        );

        $this->assertOperatorWasTold(
            'success',
            $response,
            'The coins are granted before the announcement is attempted, so a failed announcement '
            . 'must not report the charge as failed -- that is what makes the operator charge again.'
        );
    }

    public function test_the_agency_charge_notification_rides_a_queue_a_worker_consumes(): void
    {
        $agency = $this->agencyWithOwner();
        $admin = $this->panelAdmin();

        Queue::fake();

        $this->press($admin, \Modules\PaymentGateways\Admin\Actions\ChargeAction2::class, [
            'agency_id'   => $agency->id,
            'charge_type' => 'increment',
            'amount'      => 100,
            'admin_note' => 'qa note for the charge',
        ])->assertStatus(200);

        $this->assertAnnouncementQueuedForAConsumer();
    }

    // -------------------------------------------------------------- user charge

    /**
     * UsersChargeAction announces with CustomNotification::sendTranslated(), which
     * defers its own Firebase push but still writes the official message and
     * bumps the counters inline. Anything that throws in there used to travel
     * out of handle() and answer the operator "failed" for coins that had
     * already been credited.
     *
     * The facade is what throws here rather than the network, because the
     * network half of sendTranslated() is already deferred: the point of the guard is
     * that NOTHING on the announcement path decides the credit.
     */
    public function test_a_failing_announcement_cannot_report_a_credited_user_as_failed(): void
    {
        $user = User::factory()->create(['coin_balance' => 0, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $user->forceFill(['uid' => $user->id])->save();
        $admin = $this->panelAdmin();

        CustomNotification::shouldReceive('sendTranslated')
            ->andThrow(new \RuntimeException('the official message could not be written'));

        $response = $this->press($admin, \Modules\PaymentGateways\Admin\Actions\UsersChargeAction::class, [
            'userId'      => $user->id,
            'charge_type' => 'increment',
            'amount'      => 50,
            'admin_note' => 'qa note for the charge',
        ]);

        $this->assertSame(
            50.0,
            (float) $user->fresh()->coin_balance,
            'the credit itself must stand'
        );

        $this->assertSame(
            1,
            Charge::where('user_id', $user->id)->where('user_type', 'user')->count(),
            'the ledger row must stand'
        );

        $this->assertOperatorWasTold(
            'success',
            $response,
            'The user is credited before the announcement is attempted. Reporting failure here is '
            . 'what makes the operator credit the same user twice.'
        );
    }

    public function test_a_user_charge_lands_and_is_announced_when_everything_is_healthy(): void
    {
        $user = User::factory()->create(['coin_balance' => 0, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $user->forceFill(['uid' => $user->id])->save();
        $admin = $this->panelAdmin();

        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);

        $response = $this->press($admin, \Modules\PaymentGateways\Admin\Actions\UsersChargeAction::class, [
            'userId'      => $user->id,
            'charge_type' => 'increment',
            'amount'      => 50,
            'admin_note' => 'qa note for the charge',
        ]);

        $this->assertOperatorWasTold('success', $response, 'baseline: a healthy credit reports success');
        $this->assertSame(50.0, (float) $user->fresh()->coin_balance, 'baseline: the credit lands');
        $this->assertSame(
            1,
            DB::table('official_messages')->where('user_id', $user->id)->count(),
            'baseline: the user is actually told about the coins'
        );
    }

    /**
     * #252: the operator types USD, the user receives USD x rate coins, and
     * the charge total (charge level + the games "charged more than X coins"
     * condition) used to get the USD figure. Measured on production: admin-
     * charged users on every client sat far below the coin threshold they had
     * actually been charged (demo user 22: 14,000,000 coins, total 2,000).
     */
    public function test_an_admin_charge_counts_coins_toward_the_charge_total(): void
    {
        $user = User::factory()->create(['coin_balance' => 0, 'total_charge_coins' => 0, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $user->forceFill(['uid' => $user->id])->save();
        $admin = $this->panelAdmin();

        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);

        $this->press($admin, \Modules\PaymentGateways\Admin\Actions\UsersChargeAction::class, [
            'userId'      => $user->id,
            'charge_type' => 'increment',
            'amount'      => 50,
            'admin_note' => 'qa note for the charge',
        ]);

        $this->assertSame(50.0, (float) $user->fresh()->coin_balance);
        $this->assertSame(50, (int) $user->fresh()->total_charge_coins, 'the charge total counts the coins received, not the USD typed');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The announcement is off the response path, on a queue a shipped worker
     * consumes, and survives the wire.
     *
     * The serialize() is not ceremony: a queued closure that captures something
     * unserializable (a Request, a PDO handle, a model with a closure on it) is
     * accepted by the dispatcher and only explodes when the payload is written,
     * which is exactly how a notification gets silently lost in production while
     * every test stays green under the sync driver.
     */
    private function assertAnnouncementQueuedForAConsumer(): void
    {
        $consumed = $this->consumedQueues();

        Queue::assertPushed(CallQueuedClosure::class, function (CallQueuedClosure $job) use ($consumed) {
            $this->assertContains(
                $job->queue,
                $consumed,
                "The charge announcement was queued on '{$job->queue}', which no worker in "
                . self::SUPERVISOR_CONF . ' consumes -- the user would be charged and never told.'
            );

            $this->assertIsString(
                serialize($job),
                'The queued announcement must survive serialization or it never reaches the worker.'
            );

            return true;
        });
    }

    /**
     * Every queue name a worker in the shipped supervisor config consumes.
     *
     * @return string[]
     */
    private function consumedQueues(): array
    {
        $conf = file_get_contents(base_path(self::SUPERVISOR_CONF));

        $this->assertNotFalse($conf, self::SUPERVISOR_CONF . ' is the production worker config; it must exist.');

        preg_match_all('/queue:work[^\r\n]*?--queue=([^\s]+)/', $conf, $matches);

        $this->assertNotEmpty($matches[1], 'No queue:work workers found in ' . self::SUPERVISOR_CONF . '.');

        $queues = [];
        foreach ($matches[1] as $list) {
            foreach (explode(',', $list) as $queue) {
                $queues[] = trim($queue);
            }
        }

        return array_values(array_unique($queues));
    }
}
