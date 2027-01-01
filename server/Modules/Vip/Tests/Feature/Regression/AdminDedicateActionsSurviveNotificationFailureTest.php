<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Facades\CustomNotification;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * A grant that has landed must be reported as landed.
 *
 * The dedicate actions commit their write and then announce it -- but the
 * announcement sat INSIDE the same try{} whose catch answers the operator with
 * an error. CustomNotification::vips() / wareVip() / dedicateBadges() all end in
 * Common::send_firebase_notification(), a POST to fcm.googleapis.com that throws
 * ConnectionException when the host is unreachable (Common.php:1316), so one bad
 * second on the wire told the operator that a grant they had already made had
 * failed.
 *
 * What the operator does next is the damage: they press dedicate again. The VIP
 * and ware paths ADD to what is already there, so the user ends up with double
 * the days that were authorised. Nothing on these screens is idempotent and
 * nothing afterwards can tell a re-grant from a first grant.
 *
 * BadgeDedicateAction is the same shape with no transaction at all: userBadge()
 * writes the row, the announcement throws, and the operator is shown
 * "خطا غير متوقع" for a badge the user is already wearing.
 *
 * The assertions read `toastr.type`, not `status`. laravel-admin's
 * Response::error() leaves status = true and only the toast says "error"
 * (Response.php:123,134); status = false happens only when the exception
 * escapes the action entirely. Both are "the operator was told it failed", and
 * only the toast distinguishes them from success.
 *
 * Measured 2026-09-07 through the panel's _handle_action_ endpoint.
 */
class AdminDedicateActionsSurviveNotificationFailureTest extends RegressionTestCase
{
    private const SUPERVISOR_CONF = 'docker/jobs-supervisor.conf';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['o_vips', 'users_vips', 'wares', 'packs', 'badges', 'user_badges', 'admin_users'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Storage::fake(\App\Helpers\Common::webDisk());
    }

    // ---------------------------------------------------------------- fixtures

    /** FCM unreachable, thrown from the client Common::send_firebase_notification() uses. */
    private function breakFirebase(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 6: Could not resolve host: fcm.googleapis.com');
        });
    }

    private function healthyFirebase(): void
    {
        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
    }

    private function recipient(): User
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $user->forceFill(['uid' => $user->id])->save();

        return $user->fresh();
    }

    /**
     * A recipient with no push token registered, which is the ordinary state for
     * a user who has never opened the app on this install.
     *
     * It matters here because the notification helpers disagree about what to do
     * with a null token: CustomNotification::vips()/sendTranslated() pass it as a
     * scalar and send_firebase_notification() returns early, while
     * VipCommon::createUserVip() wraps it in an array -- [null] is not null --
     * and POSTs anyway. So this fixture isolates exactly one Firebase call, the
     * one VipCommon makes from inside DB::commit().
     */
    private function recipientWithoutAPushToken(): User
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => null]);
        $user->forceFill(['uid' => $user->id])->save();

        return $user->fresh();
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'qa_dedicator_' . uniqid(),
            'password'   => bcrypt('qa-dedicator'),
            'name'       => 'QA Dedicator',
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

    private function vipId(): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'level'      => 90,
            'name'       => 'QA VIP',
            'img'        => 'qa/vip.png',
            'price'      => 100,
            'expire'     => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function wareId(): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name'       => 'QA Ware ' . uniqid(),
            // a kind the store offers (4 frames, 5, 6, 12, 28; type 1 is no longer one): Modules\Mall\Services\StoreTypes::OWN_KINDS
            'type'       => 4,
            // the panel gifts a product that is sold or won (get_type 4 or 6), never one that belongs to a VIP level (1): Mall 2.1.108, owner 2026-11-04
            'get_type'   => 4,
            'price'      => 100,
            'expire'     => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function badgeId(): int
    {
        return (int) DB::table('badges')->insertGetId([
            'name'       => 'QA Badge ' . uniqid(),
            'type'       => 'normal',
            'priority'   => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function press(Admin $admin, string $action, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', array_merge([
                '_action' => str_replace(chr(92), '_', $action),
            ], $payload));
    }

    /**
     * What the operator actually sees. Both failure shapes -- Response::error()
     * (status true, toast error) and an escaped exception (status false) -- read
     * as an error here, and only that tells them whether to press again.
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

    // --------------------------------------------------------------------- vip

    /**
     * The push VipCommon::createUserVip() registers with DB::afterCommit() runs
     * from inside DB::commit() -- after the rows are written, and inside the
     * try{} whose catch answered the operator.
     */
    public function test_a_dead_firebase_host_does_not_report_a_granted_vip_as_failed(): void
    {
        $user = $this->recipientWithoutAPushToken();
        $admin = $this->panelAdmin();
        $vipId = $this->vipId();

        $this->breakFirebase();

        $response = $this->press($admin, \Modules\Vip\Admin\Actions\VipDedicateAction::class, [
            'id'        => $vipId,
            'days'      => 30,
            'user_uid' => (string) $user->uid,
        ]);

        $this->assertOperatorWasTold(
            'success',
            $response,
            'The VIP is written before the commit-time push is attempted, so a dead FCM host must '
            . 'not report it as a failure -- the operator presses dedicate again and the second '
            . 'grant ADDS to the first.'
        );

        $this->assertSame(
            1,
            DB::table('users_vips')->where('user_id', $user->id)->where('vip_id', $vipId)->count(),
            'The grant itself must survive its own announcement. (It was DB::rollBack() in that '
            . 'catch that took it away: called with no transaction of its own left, it unwinds '
            . 'whatever transaction the caller was in.)'
        );
    }

    /**
     * The other two announcements, at the source rather than at the network:
     * neither the queued one nor the inline one may decide the grant.
     */
    public function test_a_failing_announcement_does_not_report_a_granted_vip_as_failed(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();
        $vipId = $this->vipId();

        $this->healthyFirebase();

        $notifier = \Mockery::mock(\Modules\Vip\Services\VipNotifier::class);
        $notifier->shouldReceive('vips')->andThrow(new \RuntimeException('the vip announcement failed'));
        $this->app->instance(\Modules\Vip\Services\VipNotifier::class, $notifier);
        CustomNotification::shouldReceive('sendTranslated')
            ->andThrow(new \RuntimeException('the charge announcement failed'));

        $response = $this->press($admin, \Modules\Vip\Admin\Actions\VipDedicateAction::class, [
            'id'        => $vipId,
            'days'      => 30,
            'user_uid' => (string) $user->uid,
        ]);

        $this->assertOperatorWasTold('success', $response, 'a failed announcement is not a failed grant');

        $this->assertSame(
            1,
            DB::table('users_vips')->where('user_id', $user->id)->where('vip_id', $vipId)->count(),
            'The grant must stand.'
        );
    }

    public function test_a_vip_grant_lands_when_firebase_is_healthy(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();
        $vipId = $this->vipId();

        $this->healthyFirebase();

        $this->assertOperatorWasTold(
            'success',
            $this->press($admin, \Modules\Vip\Admin\Actions\VipDedicateAction::class, [
                'id'        => $vipId,
                'days'      => 30,
                'user_uid' => (string) $user->uid,
            ]),
            'baseline: a healthy grant must report success'
        );

        $this->assertSame(
            1,
            DB::table('users_vips')->where('user_id', $user->id)->where('vip_id', $vipId)->count(),
            'baseline: a healthy grant must reach the database'
        );
    }

    public function test_the_vip_grant_announcement_rides_a_queue_a_worker_consumes(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();

        Queue::fake();

        $this->press($admin, \Modules\Vip\Admin\Actions\VipDedicateAction::class, [
            'id'        => $this->vipId(),
            'days'      => 30,
            'user_uid' => (string) $user->uid,
        ])->assertStatus(200);

        $this->assertAnnouncementQueuedForAConsumer();
    }

    // -------------------------------------------------------------------- ware

    public function test_a_dead_firebase_host_does_not_report_a_granted_ware_as_failed(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();
        $wareId = $this->wareId();

        $this->breakFirebase();

        $response = $this->press($admin, \Modules\Mall\Admin\Actions\WareDedicateAction::class, [
            'id'        => $wareId,
            'days'      => 30,
            'user_uid' => (string) $user->uid,
        ]);

        $this->assertOperatorWasTold(
            'success',
            $response,
            'The pack row is committed and the operator is told "خطا غير متوقع". A second press writes '
            . 'a second pack row for the same ware.'
        );

        $this->assertSame(
            1,
            DB::table('packs')->where('user_id', $user->id)->where('target_id', $wareId)->count(),
            'The grant itself must survive its own announcement.'
        );
    }

    public function test_the_ware_grant_announcement_rides_a_queue_a_worker_consumes(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();

        Queue::fake();

        $this->press($admin, \Modules\Mall\Admin\Actions\WareDedicateAction::class, [
            'id'        => $this->wareId(),
            'days'      => 30,
            'user_uid' => (string) $user->uid,
        ])->assertStatus(200);

        $this->assertAnnouncementQueuedForAConsumer();
    }

    // ------------------------------------------------------------------- badge

    public function test_a_dead_firebase_host_does_not_report_a_granted_badge_as_failed(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();
        $badgeId = $this->badgeId();

        $this->breakFirebase();

        $response = $this->press($admin, \Modules\Badge\Admin\Actions\BadgeDedicateAction::class, [
            'id'        => $badgeId,
            'days'      => 30,
            'user_uid' => (string) $user->uid,
        ]);

        $this->assertOperatorWasTold(
            'success',
            $response,
            'The badge is already on the user -- userBadge() has no transaction around it at all -- '
            . 'and the operator is told "خطا غير متوقع".'
        );

        $this->assertSame(
            1,
            DB::table('user_badges')->where('user_id', $user->id)->where('badge_id', $badgeId)->count(),
            'The badge must survive its own announcement.'
        );
    }

    /**
     * The grid is a snapshot and this action is reached with whatever id the
     * client sends: Badge::find($request->id) returns null for a badge that was
     * deleted between the render and the press, and line 44 reads ->id off it
     * before the try{} begins. Laravel turns that warning into an ErrorException
     * which escapes the action, so the operator is shown a raw PHP message
     * instead of being told the badge is gone. Same shape AcceptAgencyAction:44
     * was given a null check for.
     */
    public function test_dedicating_a_badge_that_no_longer_exists_is_refused_with_a_message(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();

        $response = $this->press($admin, \Modules\Badge\Admin\Actions\BadgeDedicateAction::class, [
            'id'        => 0,
            'days'      => 30,
            'user_uid' => (string) $user->uid,
        ]);

        $response->assertStatus(200);

        // the recipient is found by his number, so the press reaches the badge guard and is answered by it (not by "user not found")
        $this->assertSame(__('badge::dashboard.wareNotFound'), $response->json('toastr.content'));

        $this->assertStringNotContainsStringIgnoringCase(
            'Attempt to read property',
            (string) $response->json('toastr.content'),
            'A stale badge id must be refused with a message, not with the PHP warning text.'
        );
    }

    // ------------------------------------------------------------------ helpers

    private function assertAnnouncementQueuedForAConsumer(): void
    {
        $consumed = $this->consumedQueues();

        // The announcement is the queued closure with a queue on it.
        // CustomNotification::sendTranslated() also dispatches a closure, but through
        // ->afterResponse(), which leaves ->queue null.
        $announcements = collect(Queue::pushed(CallQueuedClosure::class))
            ->filter(fn (CallQueuedClosure $job) => $job->queue !== null);

        $this->assertNotEmpty(
            $announcements,
            'The grant was not announced on any queue: either the recipient is never told, or the '
            . 'push is still riding the operator\'s response.'
        );

        foreach ($announcements as $job) {
            $this->assertContains(
                $job->queue,
                $consumed,
                "The announcement was queued on '{$job->queue}', which no worker in "
                . self::SUPERVISOR_CONF . ' consumes -- the recipient would never be told.'
            );

            // Not ceremony: a queued closure that captures something
            // unserializable is accepted by the dispatcher and only explodes
            // when the payload is written. Under the sync driver of this suite
            // that never happens, so without this the guard would stay green
            // while production silently lost every announcement.
            $this->assertIsString(
                serialize($job),
                'The queued announcement must survive serialization or it never reaches the worker.'
            );
        }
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
