<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * One VIP grant is one message to the user.
 *
 * VipDedicateAction used to announce a single admin-dedicated VIP three times:
 * VipCommon::createUserVip()'s own DB::afterCommit() push, then
 * CustomNotification::vips(), then CustomNotification::sendTranslated() -- three rows
 * in official_messages and three Firebase pushes for one grant. Measured
 * 2026-09-07 through this same panel endpoint: 3 and 3.
 *
 * This counts the actual official_messages rows and the actual HTTP calls to
 * fcm.googleapis.com, not which helper ran -- a fix that renamed the duplicate
 * instead of removing it would still fail this.
 */
class VipGrantSendsExactlyOneMessageTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['o_vips', 'users_vips', 'official_messages', 'admin_users'] as $table) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        // FirebaseNotificationService::fcmSendUrl() returns null (and never
        // reaches Http::post() at all) when firebaseProjectId() cannot resolve
        // a project id from either a stored service-account credential or
        // config('app.projectName') - the bare test DB has no
        // firebase_service_account_json setting row, and FIREBASE_PROJECT_NAME
        // is unset here, so without this the push silently no-ops before any
        // HTTP call exists for Http::fake() to record (same root cause
        // FcmProjectIdTest #219 covers for the empty-string production shape).
        config(['app.projectName' => 'qa-vip-single-message']);
    }

    private function recipient(): User
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $user->forceFill(['uid' => $user->id])->save();

        return $user->fresh();
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'qa_vip_single_' . uniqid(),
            'password'   => bcrypt('qa-vip-single'),
            'name'       => 'QA Vip Single',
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
            'level'      => 92,
            'name'       => 'QA Single-Message VIP',
            'img'        => 'qa/vip.png',
            'price'      => 100,
            'expire'     => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function dedicate(Admin $admin, int $vipId, User $user): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', [
                '_action'   => str_replace(chr(92), '_', \Modules\Vip\Admin\Actions\VipDedicateAction::class),
                'id'        => $vipId,
                'days'      => 30,
                'user_uid' => (string) $user->uid,
            ]);
    }

    private function fcmCallCount(): int
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains((string) $pair[0]->url(), 'fcm.googleapis.com'))
            ->count();
    }

    public function test_one_admin_vip_grant_produces_exactly_one_official_message_and_one_push(): void
    {
        $user = $this->recipient();
        $admin = $this->panelAdmin();
        $vipId = $this->vipId();

        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);

        $this->dedicate($admin, $vipId, $user)->assertStatus(200);

        $this->assertSame(
            1,
            DB::table('official_messages')->where('user_id', $user->id)->count(),
            'A single VIP grant must write exactly one official message to the recipient.'
        );

        $this->assertSame(
            1,
            $this->fcmCallCount(),
            'A single VIP grant must trigger exactly one Firebase push to the recipient.'
        );
    }
}
