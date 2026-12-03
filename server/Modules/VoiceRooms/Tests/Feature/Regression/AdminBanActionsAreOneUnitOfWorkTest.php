<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Modules\VoiceRooms\Support\RoomData;

use Tests\Feature\Regression\RegressionTestCase;
use App\Models\Admin;
use App\Models\Ban;
use App\Models\User;
use App\Services\BanGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * A ban is one decision, so it is one unit of work.
 *
 * BanUser writes up to four `bans` rows in a row -- one per IP the account has
 * used, then device, then account, then the action ban -- with no transaction
 * around any of them, and calls Common::upload() inside each branch. Anything
 * that fails part way through leaves the ban half applied: the device is banned
 * and the account is not, and the operator is told the ban failed for a ban that
 * is partly in force.
 *
 * The announcement afterwards is the second half. CustomNotification::banUser()
 * POSTs to fcm.googleapis.com inline (Common.php:1316) and nothing catches it,
 * so a dead FCM host escapes handle(), laravel-admin answers status:false -- and
 * BanGuard::invalidate() on the line below it never runs, which is what makes
 * the ban actually take effect on the read path instead of up to 12 seconds
 * later.
 *
 * Measured 2026-09-07 through the panel's _handle_action_ endpoint.
 *
 * NOT what this file guards: RoomData::sendToStream() is not an outbound HTTP call
 * from this path any more. RoomDataTrait::pushRoomData() queues a
 * PushStreamDataJob and swallows its own Throwable, so it can neither fail nor
 * block the ban. Only the Firebase call can.
 */
class AdminBanActionsAreOneUnitOfWorkTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['bans', 'ban_types', 'admin_users'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Storage::fake(\App\Helpers\Common::webDisk());
    }

    // ---------------------------------------------------------------- fixtures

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

    private function target(): User
    {
        $user = User::factory()->create([
            'is_logout'     => 0,
            'notification_id' => 'qa-fcm-token',
            'device_token'  => 'qa-device-' . uniqid(),
        ]);
        $user->forceFill(['uid' => $user->id])->save(); // users.original_uid is gone with the special id (the base has ONE number)

        return $user->fresh();
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'qa_banner_' . uniqid(),
            'password'   => bcrypt('qa-banner'),
            'name'       => 'QA Banner',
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

    private function press(Admin $admin, string $action, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', array_merge([
                '_action' => str_replace(chr(92), '_', $action),
            ], $payload));
    }

    private function assertOperatorWasTold(string $type, TestResponse $response, string $because): void
    {
        $response->assertStatus(200);

        $this->assertSame(
            $type,
            $response->json('toastr.type'),
            $because . "\nThe screen said: " . json_encode($response->json('toastr'), JSON_UNESCAPED_UNICODE)
        );
    }

    private function banRowsFor(User $user): int
    {
        return Ban::query()->where('uid', $user->uid)->count();
    }

    /**
     * Fail the LAST of the requested writes, the way a disk or a deadlock would.
     *
     * Matched on device_number rather than on type: only the account row (no device) can be
     * singled out that way.
     */
    private function breakTheAccountRow(): void
    {
        Ban::creating(function (Ban $ban) {
            if ($ban->device_number === null && $ban->ip === null) {
                throw new \RuntimeException('the account ban row could not be written');
            }
        });
    }

    // ---------------------------------------------------------------- BanUser

    public function test_a_ban_that_cannot_finish_does_not_leave_half_of_itself_in_force(): void
    {
        $user = $this->target();
        $admin = $this->panelAdmin();

        $this->healthyFirebase();
        $this->breakTheAccountRow();

        $this->press($admin, \App\Admin\Actions\BanUser::class, [
            'uid'           => $user->uid,
            'duration'       => '1d', // preset (#123)
            'description' => 'qa',
            'type'           => ['device', 'normal'],
        ]);

        $this->assertSame(
            0,
            $this->banRowsFor($user),
            'The device ban was committed on its own and the account ban was not: the operator asked '
            . 'for both, was told the ban failed, and the user is banned on one axis and not the other. '
            . 'The four writes have no transaction around them.'
        );
    }

    public function test_a_dead_firebase_host_does_not_report_an_applied_ban_as_failed(): void
    {
        $user = $this->target();
        $admin = $this->panelAdmin();

        $this->breakFirebase();

        $response = $this->press($admin, \App\Admin\Actions\BanUser::class, [
            'uid'           => $user->uid,
            'duration'       => '1d', // preset (#123)
            'description' => 'qa',
            'type'           => ['device', 'normal'],
        ]);

        $this->assertSame(2, $this->banRowsFor($user), 'fixture precondition: the ban is applied');

        $this->assertOperatorWasTold(
            'success',
            $response,
            'The bans are already written when CustomNotification::banUser() POSTs to Firebase. '
            . 'Nothing catches that POST, so the operator is told the ban failed for a ban that is '
            . 'in force.'
        );
    }

    /**
     * The line the announcement jumps over. BanGuard caches "not banned" for 12
     * seconds, and BanUser invalidates that snapshot on the line AFTER the
     * Firebase call -- so when the call throws, the ban it just wrote is not
     * enforced on the read path.
     */
    public function test_a_dead_firebase_host_does_not_delay_enforcement_of_the_ban(): void
    {
        $user = $this->target();
        $admin = $this->panelAdmin();

        // Warm the snapshot the middleware reads, as any request by this user
        // would have done a moment before the ban.
        $probe = Request::create('/api/probe', 'GET', server: ['REMOTE_ADDR' => '203.0.113.9']);
        $probe->headers->set('x-device-token', $user->device_token);
        $this->assertNull(app(BanGuard::class)->loginBanMessage($user->uid, $probe));

        $this->breakFirebase();

        $this->press($admin, \App\Admin\Actions\BanUser::class, [
            'uid'           => $user->uid,
            'duration'       => '1d', // preset (#123)
            'description' => 'qa',
            'type'           => ['device', 'normal'],
        ]);

        $this->assertNotNull(
            app(BanGuard::class)->loginBanMessage($user->uid, $probe),
            'The ban is written but still not enforced: BanGuard::invalidate() sits BELOW the '
            . 'Firebase call in BanUser::handle(), so a failed push leaves the banned user logging '
            . 'in against a cached "not banned" snapshot.'
        );
    }

    public function test_a_ban_applied_with_a_healthy_push_still_works(): void
    {
        $user = $this->target();
        $admin = $this->panelAdmin();

        $this->healthyFirebase();

        $response = $this->press($admin, \App\Admin\Actions\BanUser::class, [
            'uid'           => $user->uid,
            'duration'       => '1d', // preset (#123)
            'description' => 'qa',
            'type'           => ['device', 'normal'],
        ]);

        $this->assertOperatorWasTold('success', $response, 'baseline: a healthy ban must report success');
        $this->assertSame(2, $this->banRowsFor($user), 'baseline: both ban rows must land');
    }

    /**
     * The refusal path must keep working: asking again for a ban the user
     * already has is reported as such, and writes nothing new.
     */
    public function test_repeating_a_ban_that_is_still_in_force_is_refused(): void
    {
        $user = $this->target();
        $admin = $this->panelAdmin();

        $this->healthyFirebase();

        $payload = [
            'uid'           => $user->uid,
            'duration'       => '1d', // preset (#123)
            'description' => 'qa',
            'type'           => ['device', 'normal'],
        ];

        $this->press($admin, \App\Admin\Actions\BanUser::class, $payload);
        $response = $this->press($admin, \App\Admin\Actions\BanUser::class, $payload);

        $this->assertOperatorWasTold('error', $response, 'a duplicate ban must be refused');
        $this->assertSame(2, $this->banRowsFor($user), 'a refused duplicate must not write more rows');
    }

    // ----------------------------------------------------------- BanRoomAction

    /**
     * BanRoomAction writes ONE row, so it has nothing to leave half done -- the
     * "several writes without a transaction" reading does not apply to it. What
     * does apply is the announcement: RoomData::sendToStream() is queued and
     * swallows its own errors, so this screen is already safe, and this test
     * exists to keep it that way rather than to prove a fault.
     */
    public function test_closing_a_room_reports_what_it_did(): void
    {
        $owner = $this->target();
        $admin = $this->panelAdmin();

        if (!Schema::hasTable('rooms') || !Schema::hasTable('bans_rooms')) {
            $this->markTestSkipped('rooms / bans_rooms missing in the test DB.');
        }

        $roomId = DB::table('rooms')->insertGetId([
            'numid'      => 'qa-' . uniqid(),
            'uid'        => $owner->id,
            'type'       => 'audio',
            'room_name'  => 'QA Room',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->healthyFirebase();

        $response = $this->press($admin, \Modules\VoiceRooms\Admin\Actions\BanRoomAction::class, [
            'uid'     => $owner->uid,
            'duration' => 5,
            'type'     => 'audio',
        ]);

        $this->assertOperatorWasTold('success', $response, 'closing a live room must report success');
        $this->assertSame(1, DB::table('bans_rooms')->where('room_id', $roomId)->count());
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }
}
