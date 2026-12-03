<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * POST admin/save-fcm-token stores the caller's own browser push token. It is open to every panel actor on purpose
 * (AdminRbacGuard VIEWONLY_ALLOW, the RBAC ratchet's ALLOWED list), so it must accept a token's shape only - it used to
 * write whatever `token` held (an array, a megabyte, markup). It lands in admin_web_push_tokens, one row per browser.
 */
class SaveAdminFcmTokenTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-fcm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA fcm',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-fcm-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        // one unrelated grant, as every real panel account has: the bare admin.permission middleware lets a role in
        // only when it holds a slug-scoped permission (empty http_path)
        $permissionId = DB::table('admin_permissions')->where('slug', 'browse-users')->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => 'browse-users', 'slug' => 'browse-users', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->admin = Admin::findOrFail($id);
    }

    private function send(mixed $token)
    {
        return $this->actingAs($this->admin, 'admin')->postJson('/admin/save-fcm-token', ['token' => $token]);
    }

    /** @return list<string> the browsers of the caller */
    private function stored(): array
    {
        return DB::table('admin_web_push_tokens')->where('admin_id', $this->admin->id)->pluck('token')->all();
    }

    public function test_a_real_token_is_stored_on_the_callers_own_row(): void
    {
        $token = 'dQw4w9WgXcQ:APA91bH' . str_repeat('x_Y-1', 30);

        $this->send($token)->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame([$token], $this->stored());

        $this->send($token)->assertOk();
        $this->assertSame([$token], $this->stored(), 'the same browser twice is still one row');
    }

    public function test_a_value_that_is_not_a_token_is_refused_and_nothing_is_stored(): void
    {
        foreach ([['a', 'b'], '<script>alert(1)</script>', str_repeat('a', 513), 'abc def', ''] as $bad) {
            $this->send($bad)->assertStatus(422);
        }

        $this->assertSame([], $this->stored());
    }

    public function test_a_browser_that_signs_in_as_another_account_moves_to_it(): void
    {
        $token = 'moved:' . str_repeat('x_Y-1', 20);
        $this->send($token)->assertOk();
        $otherId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-fcm-other-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA other', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);

        \App\Models\AdminWebPushToken::remember($otherId, $token);

        $this->assertSame([], $this->stored(), 'the first account no longer receives what is for this browser');
        $this->assertSame(1, DB::table('admin_web_push_tokens')->where('admin_id', $otherId)->count());
    }

    public function test_signing_out_forgets_this_browsers_token_and_no_notification_reaches_it_after(): void
    {
        $mine = 'mine:' . str_repeat('x_Y-1', 20);
        $otherBrowser = 'other-browser:' . str_repeat('x_Y-1', 20);
        $strangers = 'stranger:' . str_repeat('x_Y-1', 20);
        $strangerId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-fcm-stranger-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA stranger', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        \App\Models\AdminWebPushToken::remember($strangerId, $strangers);
        \App\Models\AdminWebPushToken::remember((int) $this->admin->id, $otherBrowser);
        // the browser registers: the answer names it with a cookie
        $cookie = $this->send($mine)->assertOk()->getCookie(\App\Models\AdminWebPushToken::BROWSER_COOKIE);
        $this->assertNotNull($cookie, 'the registration names the browser');
        $this->assertEqualsCanonicalizing([$mine, $otherBrowser], $this->stored());

        // another account's browser cookie in the sign-out of this account changes nothing of the other account's rows
        $this->actingAs($this->admin, 'admin')->withCookie(\App\Models\AdminWebPushToken::BROWSER_COOKIE, $cookie->getValue())->get('/admin/auth/logout');

        $this->assertSame([$otherBrowser], $this->stored(), 'only the browser that signed out is forgotten');
        $this->assertSame([$strangers], DB::table('admin_web_push_tokens')->where('admin_id', $strangerId)->pluck('token')->all());

        // and nothing reaches that browser any more
        \Illuminate\Support\Facades\Http::fake(['fcm.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['name' => 'ok'], 200)]);
        config(['app.projectName' => 'qa-logout']);
        \Illuminate\Support\Facades\Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        \App\Helpers\AdminNotificationHelper::notify('qa_logout_type', 'T', 'B');
        $sentTo = [];
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use (&$sentTo) {
            $sentTo[] = $request['message']['token'];

            return true;
        });
        $this->assertNotContains($mine, $sentTo);
        $this->assertContains($otherBrowser, $sentTo);
    }

    public function test_a_sign_out_with_a_forged_cookie_forgets_nothing_of_another_account(): void
    {
        $strangerId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-fcm-stranger2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA stranger', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = \App\Models\AdminWebPushToken::remember($strangerId, 'victim:' . str_repeat('x_Y-1', 20));

        $this->actingAs($this->admin, 'admin')->withCookie(\App\Models\AdminWebPushToken::BROWSER_COOKIE, $row->token_hash)->get('/admin/auth/logout');

        $this->assertSame(1, DB::table('admin_web_push_tokens')->where('admin_id', $strangerId)->count());
    }

    public function test_only_a_sign_out_of_the_panel_guard_forgets_the_browser(): void
    {
        $row = \App\Models\AdminWebPushToken::remember((int) $this->admin->id, 'guard:' . str_repeat('x_Y-1', 20));
        request()->cookies->set(\App\Models\AdminWebPushToken::BROWSER_COOKIE, $row->token_hash);
        $listener = new \App\Listeners\ForgetBrowserPushTokenOnLogout();

        $listener->handle(new \Illuminate\Auth\Events\Logout('web', $this->admin));
        $this->assertSame(1, DB::table('admin_web_push_tokens')->where('token_hash', $row->token_hash)->count(), 'another guard signing out forgets nothing');

        $listener->handle(new \Illuminate\Auth\Events\Logout('admin', $this->admin));
        $this->assertSame(0, DB::table('admin_web_push_tokens')->where('token_hash', $row->token_hash)->count());
    }

}
