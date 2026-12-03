<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Models\Admin;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BootsRealtimeWorker;
use Tests\TestCase;

/**
 * POST /panel-broadcasting/auth (the panels' bells, the 'admin' session) answers a JSON object, always: {auth, channel_data?} on a 200,
 * else a JSON error with its status. Same driver-built-at-boot trap as the app's /api/broadcasting/auth: keys saved after the worker
 * booted were an empty 200, keys changed after it signed with the old secret.
 */
final class PanelChannelAuthAnswerShapeTest extends TestCase
{
    use BootsRealtimeWorker;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();
        $this->forgetRealtimeKeys();
    }

    /** a panel channel of the kind the bells use: the staff member's own, behind the 'admin' guard */
    private function bootPanelWorker(): void
    {
        $this->bootWorker(function () {
            Broadcast::channel('qa-panel.bell.{id}', fn ($admin, $id) => (int) $admin->id === (int) $id, ['guards' => ['admin']]);
        });
    }

    private function staff(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-bell-' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'qa bell',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Admin::query()->findOrFail($id);
    }

    private function auth(?Admin $admin, string $channel, array $body = []): TestResponse
    {
        if ($admin !== null) {
            $this->actingAs($admin, 'admin');
        }

        return $this->postJson('/panel-broadcasting/auth', $body + ['socket_id' => '123.456', 'channel_name' => $channel]);
    }

    public function test_keys_saved_after_the_worker_booted_get_a_signed_object_not_an_empty_200(): void
    {
        $this->bootPanelWorker();
        $this->assertInstanceOf(NullBroadcaster::class, app(BroadcastManager::class)->driver('pusher'), 'precondition: the worker booted without keys');
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $admin = $this->staff();
        $channel = 'private-qa-panel.bell.' . $admin->id;

        $answer = $this->assertJsonObject($this->auth($admin, $channel)->assertOk());

        $this->assertSame($this->pusherAuth('qa-key', 'qa-secret', $channel), $answer['auth']);
    }

    public function test_keys_the_admin_changed_after_boot_sign_with_the_new_secret(): void
    {
        $this->adminSaves($this->realtimeKeys('old-key', 'old-secret'));
        $this->bootPanelWorker();
        $this->adminSaves($this->realtimeKeys('new-key', 'new-secret'));
        $admin = $this->staff();
        $channel = 'private-qa-panel.bell.' . $admin->id;

        $answer = $this->assertJsonObject($this->auth($admin, $channel)->assertOk());

        $this->assertSame($this->pusherAuth('new-key', 'new-secret', $channel), $answer['auth']);
    }

    public function test_another_staff_members_bell_and_a_guest_are_refused_with_a_json_object(): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootPanelWorker();
        $admin = $this->staff();
        $other = $this->staff();

        $this->assertJsonObject($this->auth(null, 'private-qa-panel.bell.' . $admin->id)->assertForbidden());
        $this->assertJsonObject($this->auth($admin, 'private-qa-panel.bell.' . $other->id)->assertForbidden());
    }

    public function test_a_malformed_or_missing_socket_id_is_a_json_403_not_a_server_error(): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootPanelWorker();
        $admin = $this->staff();
        $channel = 'private-qa-panel.bell.' . $admin->id;

        $this->assertJsonObject($this->auth($admin, $channel, ['socket_id' => 'not-a-socket'])->assertForbidden());
        $this->assertJsonObject($this->auth($admin, $channel, ['socket_id' => ['123.456']])->assertForbidden());
    }

    /** @dataProvider unsignedAnswers */
    public function test_an_answer_that_is_not_a_signed_object_is_a_json_503_never_a_200(array $answer): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootPanelWorker();
        $this->defaultDriverAnswers($answer);
        $admin = $this->staff();

        $response = $this->auth($admin, 'private-qa-panel.bell.' . $admin->id)->assertStatus(503);

        $this->assertSame('realtime_unavailable', $this->assertJsonObject($response)['error'] ?? null);
    }

    public function test_a_driver_that_answers_nothing_is_a_json_503_never_an_empty_200(): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootPanelWorker();
        config(['broadcasting.default' => 'log']);
        $admin = $this->staff();

        $response = $this->auth($admin, 'private-qa-panel.bell.' . $admin->id)->assertStatus(503);

        $this->assertSame('realtime_unavailable', $this->assertJsonObject($response)['error'] ?? null);
    }
}
